<?php

namespace Fedale\RbacBundle\Command;

use Fedale\RbacBundle\Cache\CacheKeys;
use Fedale\RbacBundle\Contract\ItemStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Clears only the bundle's RBAC cache keys (the item graph and the rule keys
 * attached to items) from the configured pool, without flushing the rest of
 * the pool. Useful after seeding the tables out-of-band (SQL/fixtures), which
 * bypasses the write API's automatic invalidation.
 *
 * Clears the current tenant's keys (TenantContextInterface); without tenants,
 * the only set there is.
 *
 * Registered only when the cache is enabled.
 */
#[AsCommand(
    name: 'rbac:cache:clear',
    description: 'Clear the RBAC cache (item graph + rule keys)',
)]
final class ClearCacheCommand extends Command
{
    public function __construct(
        private readonly CacheItemPoolInterface $pool,
        private readonly ItemStorageInterface $items,
        private readonly TenantContextInterface $tenants,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $tenantId = $this->tenants->getTenantId();
        $keys = [CacheKeys::items($tenantId)];

        foreach ($this->items->allItems() as $item) {
            if (null !== $item->ruleName) {
                $keys[] = CacheKeys::rule($item->ruleName, $tenantId);
            }
        }

        $keys = array_values(array_unique($keys));
        $this->pool->deleteItems($keys);

        $io->success(sprintf('Cleared %d RBAC cache key(s) of tenant "%s".', \count($keys), $tenantId));

        return Command::SUCCESS;
    }
}
