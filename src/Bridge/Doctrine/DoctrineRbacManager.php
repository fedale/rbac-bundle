<?php

namespace Fedale\RbacBundle\Bridge\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthAssignment;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthItem;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthItemChild;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthRule;
use Fedale\RbacBundle\Cache\CacheKeys;
use Fedale\RbacBundle\Contract\RbacManagerInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Fedale\RbacBundle\Enum\AuthItemType;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Doctrine implementation of the RBAC write API. Each mutation flushes,
 * invalidates the affected cache (item graph / rule) and resets what the bundle
 * keeps in memory ($memos: the graphs, the rules, the role hierarchy, the
 * assignments), so subsequent decisions in the same process immediately see the
 * new state.
 *
 * Fail-loud: inconsistent operations (missing item, duplicates) throw — this is
 * an administrative tool, not a silent API.
 */
final class DoctrineRbacManager implements RbacManagerInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?CacheItemPoolInterface $cache = null,
        private readonly ?TenantContextInterface $tenants = null,
        /** @var iterable<ResetInterface> */
        private readonly iterable $memos = [],
    ) {
    }

    public function addItem(string $name, AuthItemType $type, ?string $description = null, ?string $ruleName = null): void
    {
        if (null !== $this->em->find(AuthItem::class, $name)) {
            throw new \RuntimeException(sprintf('auth_item "%s" already exists.', $name));
        }

        $item = (new AuthItem())
            ->setName($name)
            ->setType($type)
            ->setDescription($description);

        if (null !== $ruleName) {
            $item->setRule($this->requireRule($ruleName));
        }

        $this->em->persist($item);
        $this->em->flush();

        $this->invalidateGraph();
    }

    /**
     * The edges and the assignments of the item are removed through the entity manager, in the
     * same flush: the foreign keys' ON DELETE CASCADE would remove the rows, but an edge or an
     * assignment the entity manager already holds would stay managed, pointing at a removed item,
     * and fail the next flush.
     */
    public function removeItem(string $name): void
    {
        $item = $this->requireItem($name);

        $edges = $this->em->getRepository(AuthItemChild::class);
        foreach ([...$edges->findBy(['parent' => $item]), ...$edges->findBy(['child' => $item])] as $edge) {
            $this->em->remove($edge);
        }
        foreach ($this->em->getRepository(AuthAssignment::class)->findBy(['item' => $item]) as $assignment) {
            $this->em->remove($assignment);
        }
        $this->em->remove($item);
        $this->em->flush();

        $this->invalidateGraph();
    }

    /**
     * The name is the primary key the edges and the assignments point at: the item is copied
     * under the new name, its edges and assignments are recreated on the copy, then the old
     * item is removed, in one flush.
     */
    public function renameItem(string $name, string $newName): void
    {
        $item = $this->requireItem($name);
        if ($name === $newName) {
            return;
        }
        if (null !== $this->em->find(AuthItem::class, $newName)) {
            throw new \RuntimeException(sprintf('auth_item "%s" already exists.', $newName));
        }

        $renamed = (new AuthItem())
            ->setName($newName)
            ->setType($item->getType())
            ->setDescription($item->getDescription())
            ->setRule($item->getRule())
            ->setData($item->getData());
        $this->em->persist($renamed);

        $edges = $this->em->getRepository(AuthItemChild::class);
        foreach ([...$edges->findBy(['parent' => $item]), ...$edges->findBy(['child' => $item])] as $edge) {
            $parent = $edge->getParent() === $item ? $renamed : $edge->getParent();
            $child = $edge->getChild() === $item ? $renamed : $edge->getChild();
            $this->em->remove($edge);
            $this->em->persist(new AuthItemChild($parent, $child));
        }
        foreach ($this->em->getRepository(AuthAssignment::class)->findBy(['item' => $item]) as $assignment) {
            $this->em->remove($assignment);
            $this->em->persist(new AuthAssignment($renamed, $assignment->getUserId(), $assignment->getTenantId()));
        }
        $this->em->remove($item);
        $this->em->flush();
        $this->invalidateGraph();
    }

    public function describeItem(string $name, ?string $description): void
    {
        $item = $this->requireItem($name);
        if ($item->getDescription() === $description) {
            return;
        }
        $item->setDescription($description);
        $this->em->flush();
        // The items are cached with their descriptions.
        $this->invalidateGraph();
    }

    public function addChild(string $parent, string $child): void
    {
        $parentItem = $this->requireItem($parent);
        $childItem = $this->requireItem($child);

        if (null !== $this->em->find(AuthItemChild::class, ['parent' => $parentItem, 'child' => $childItem])) {
            throw new \RuntimeException(sprintf('Edge "%s" -> "%s" already exists.', $parent, $child));
        }

        $this->em->persist(new AuthItemChild($parentItem, $childItem));
        $this->em->flush();

        $this->invalidateGraph();
    }

    public function removeChild(string $parent, string $child): void
    {
        $edge = $this->em->find(AuthItemChild::class, [
            'parent' => $this->requireItem($parent),
            'child' => $this->requireItem($child),
        ]);

        if (null === $edge) {
            throw new \RuntimeException(sprintf('Edge "%s" -> "%s" does not exist.', $parent, $child));
        }

        $this->em->remove($edge);
        $this->em->flush();

        $this->invalidateGraph();
    }

    public function assign(string $userId, string $item, string $tenantId = TenantContextInterface::GLOBAL): void
    {
        $authItem = $this->requireItem($item);

        if (null !== $this->em->find(AuthAssignment::class, ['item' => $authItem, 'userId' => $userId, 'tenantId' => $tenantId])) {
            throw new \RuntimeException(sprintf('"%s" is already assigned to "%s" in tenant "%s".', $item, $userId, $tenantId));
        }

        $this->em->persist(new AuthAssignment($authItem, $userId, $tenantId));
        $this->em->flush();
        // Assignments are not persistently cached (per-request memoization only).
        $this->resetMemos();
    }

    public function revoke(string $userId, string $item, string $tenantId = TenantContextInterface::GLOBAL): void
    {
        $assignment = $this->em->find(AuthAssignment::class, [
            'item' => $this->requireItem($item),
            'userId' => $userId,
            'tenantId' => $tenantId,
        ]);

        if (null === $assignment) {
            throw new \RuntimeException(sprintf('"%s" is not assigned to "%s" in tenant "%s".', $item, $userId, $tenantId));
        }

        $this->em->remove($assignment);
        $this->em->flush();
        $this->resetMemos();
    }

    public function addRule(string $name, ?string $serviceId = null, ?string $expression = null): void
    {
        if ((null === $serviceId) === (null === $expression)) {
            throw new \RuntimeException('Provide exactly one of serviceId or expression.');
        }

        if (null !== $this->em->find(AuthRule::class, $name)) {
            throw new \RuntimeException(sprintf('auth_rule "%s" already exists.', $name));
        }

        $rule = (new AuthRule())
            ->setName($name)
            ->setServiceId($serviceId)
            ->setExpression($expression);

        $this->em->persist($rule);
        $this->em->flush();

        $this->invalidateRule($name);
    }

    public function removeRule(string $name): void
    {
        $rule = $this->em->find(AuthRule::class, $name);

        if (null === $rule) {
            throw new \RuntimeException(sprintf('auth_rule "%s" does not exist.', $name));
        }

        // FK rule_name ON DELETE SET NULL detaches the rule from its items.
        $this->em->remove($rule);
        $this->em->flush();

        $this->invalidateRule($name);
        $this->invalidateGraph();
    }

    private function requireItem(string $name): AuthItem
    {
        $item = $this->em->find(AuthItem::class, $name);

        if (null === $item) {
            throw new \RuntimeException(sprintf('auth_item "%s" does not exist.', $name));
        }

        return $item;
    }

    private function requireRule(string $name): AuthRule
    {
        $rule = $this->em->find(AuthRule::class, $name);

        if (null === $rule) {
            throw new \RuntimeException(sprintf('auth_rule "%s" does not exist.', $name));
        }

        return $rule;
    }

    private function invalidateGraph(): void
    {
        $this->cache?->deleteItem(CacheKeys::items($this->tenantId()));
        $this->resetMemos();
    }

    private function invalidateRule(string $name): void
    {
        $this->cache?->deleteItem(CacheKeys::rule($name, $this->tenantId()));
        $this->resetMemos();
    }

    private function resetMemos(): void
    {
        foreach ($this->memos as $memo) {
            $memo->reset();
        }
    }

    /** The tenant whose graph is written: the current one (its RBAC schema). */
    private function tenantId(): string
    {
        return $this->tenants?->getTenantId() ?? TenantContextInterface::GLOBAL;
    }
}
