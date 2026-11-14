<?php

namespace Fedale\RbacBundle\Bridge\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Fedale\RbacBundle\Bridge\Doctrine\Repository\AuthAssignmentRepository;
use Fedale\RbacBundle\Contract\TenantContextInterface;

/**
 * `auth_assignment` table (Yii2 RBAC): associates an auth item (role *or*
 * permission) with a user. The system's single user->item source (see README:
 * User::getRoles() reads this table). Composite PK (item_name, user_id,
 * tenant_id); item_name FK -> auth_item.name with ON DELETE CASCADE. Only
 * `created_at`.
 *
 * `tenant_id` scopes the assignment to a tenant; the reserved value 'global'
 * (the default) makes it apply in every tenant.
 *
 * `user_id` is VARCHAR(255) (not 64 as in Yii2) to accommodate Symfony
 * identifiers (e.g. email).
 */
#[ORM\Entity(repositoryClass: AuthAssignmentRepository::class)]
#[ORM\Table(name: 'auth_assignment')]
#[ORM\Index(columns: ['user_id', 'tenant_id'], name: 'idx_auth_assignment_user')]
#[ORM\HasLifecycleCallbacks]
class AuthAssignment
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: AuthItem::class)]
    #[ORM\JoinColumn(name: 'item_name', referencedColumnName: 'name', onDelete: 'CASCADE')]
    private AuthItem $item;

    #[ORM\Id]
    #[ORM\Column(name: 'user_id', length: 255)]
    private string $userId = '';

    #[ORM\Id]
    #[ORM\Column(name: 'tenant_id', length: 64, options: ['default' => TenantContextInterface::GLOBAL])]
    private string $tenantId = TenantContextInterface::GLOBAL;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct(AuthItem $item, string $userId, string $tenantId = TenantContextInterface::GLOBAL)
    {
        $this->item = $item;
        $this->userId = $userId;
        $this->tenantId = $tenantId;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    public function getItem(): AuthItem
    {
        return $this->item;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function getTenantId(): string
    {
        return $this->tenantId;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }
}
