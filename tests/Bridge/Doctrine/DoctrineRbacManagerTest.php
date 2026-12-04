<?php

declare(strict_types=1);

namespace Fedale\RbacBundle\Tests\Bridge\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Repository\RepositoryFactory;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Fedale\RbacBundle\Bridge\Doctrine\DoctrineRbacManager;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthAssignment;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthItem;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthItemChild;
use Fedale\RbacBundle\Enum\AuthItemType;
use PHPUnit\Framework\TestCase;

/**
 * The Doctrine manager against a real entity manager (SQLite in memory).
 */
final class DoctrineRbacManagerTest extends TestCase
{
    private EntityManager $em;

    private DoctrineRbacManager $rbac;

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([\dirname(__DIR__, 3).'/src/Bridge/Doctrine/Entity'], true);
        $config->enableNativeLazyObjects(true);
        // The bundle's repositories are services (ManagerRegistry): plain ones do here.
        $config->setRepositoryFactory(new class implements RepositoryFactory {
            /** @var array<class-string, EntityRepository<object>> */
            private array $repositories = [];

            public function getRepository(EntityManagerInterface $entityManager, string $entityName): EntityRepository
            {
                return $this->repositories[$entityName] ??= new EntityRepository($entityManager, $entityManager->getClassMetadata($entityName));
            }
        });
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        $this->em = new EntityManager($connection, $config);
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        $this->rbac = new DoctrineRbacManager($this->em);
    }

    public function testDescribingAnItemKeepsItsEdgesAndAssignments(): void
    {
        $this->rbac->addItem('ROLE_EDITOR', AuthItemType::ROLE, 'Edits');
        $this->rbac->addItem('post.edit', AuthItemType::PERMISSION);
        $this->rbac->addChild('ROLE_EDITOR', 'post.edit');
        $this->rbac->assign('ada@example.com', 'ROLE_EDITOR');

        $this->rbac->describeItem('ROLE_EDITOR', 'Edits the posts');
        $this->em->clear();
        self::assertSame('Edits the posts', $this->em->find(AuthItem::class, 'ROLE_EDITOR')?->getDescription());
        self::assertCount(1, $this->em->getRepository(AuthItemChild::class)->findAll());
        self::assertCount(1, $this->em->getRepository(AuthAssignment::class)->findAll());

        $this->rbac->describeItem('ROLE_EDITOR', null);
        $this->em->clear();
        self::assertNull($this->em->find(AuthItem::class, 'ROLE_EDITOR')?->getDescription());

        $this->expectException(\RuntimeException::class);
        $this->rbac->describeItem('ROLE_NOBODY', 'Nobody');
    }

    public function testRemovingAnItemTakesItsEdgesAndAssignmentsTheEntityManagerHolds(): void
    {
        $this->rbac->addItem('ROLE_EDITOR', AuthItemType::ROLE);
        $this->rbac->addItem('post.edit', AuthItemType::PERMISSION);
        $this->rbac->addChild('ROLE_EDITOR', 'post.edit');
        // Assigned in this entity manager: the assignment and the edge are managed.
        $this->rbac->assign('ada@example.com', 'post.edit');

        $this->rbac->removeItem('post.edit');

        // A later write flushes cleanly: nothing managed points at the removed item.
        $this->rbac->addItem('post.read', AuthItemType::PERMISSION);
        $this->em->clear();
        self::assertNull($this->em->find(AuthItem::class, 'post.edit'));
        self::assertSame([], $this->em->getRepository(AuthAssignment::class)->findAll());
        self::assertSame([], $this->em->getRepository(AuthItemChild::class)->findAll());
        self::assertNotNull($this->em->find(AuthItem::class, 'ROLE_EDITOR'));
    }
}
