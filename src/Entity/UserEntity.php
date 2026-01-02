<?php

namespace App\Entity;

use App\Enum\UserStatusEnum;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'bzowl_users')]
final class UserEntity implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'external_id', type: Types::STRING, length: 50, nullable: true)]
    private ?string $bzbbId = null;

    // this is a "call sign" of a player
    #[ORM\Column(name: 'username', type: Types::STRING, length: 180, unique: true)]
    private ?string $username = null;

    // We don't necessarily need a password if BZBB handles it,
    // but the interface requires the method.
    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    /**
     * This is where we store the permissions we got from BZBB.
     * We store them as JSON so we can keep a simple list like
     * ['allow_edit_static_pages', 'allow_add_news']
     */
    #[ORM\Column(type: 'json')]
    private array $permissions = [];

    #[ORM\Column(type: 'string', enumType: UserStatusEnum::class)]
    private UserStatusEnum $status = UserStatusEnum::ACTIVE;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBzbbId(): ?string
    {
        return $this->bzbbId;
    }

    public function setBzbbId(?string $bzbbId): self
    {
        $this->bzbbId = $bzbbId;

        return $this;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     * Used by Symfony for "Welcome, User!" messages.
     */
    public function getUserIdentifier(): string
    {
        return (string)$this->username;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        // Symfony requires at least one role.
        $roles = ['ROLE_USER'];

        // OPTIONAL: If you want to map a specific permission to a Symfony Role
        // (This helps if you use standard Symfony checks like IsGranted('ROLE_ADMIN'))
        if ($this->hasPermission('is_admin')) {
            $roles[] = 'ROLE_ADMIN';
        }

        return array_unique($roles);
    }

    /**
     * Custom method to check your BZBB permissions
     */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * Set the permissions (called during Login)
     */
    public function setPermissions(array $permissions): self
    {
        $this->permissions = $permissions;

        return $this;
    }

    public function getPermissions(): array
    {
        return $this->permissions;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): self
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
    }

    public function getStatus(): UserStatusEnum
    {
        return $this->status;
    }

    public function setStatus(UserStatusEnum $status): void
    {
        $this->status = $status;
    }
}
