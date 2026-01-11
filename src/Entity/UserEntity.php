<?php

namespace App\Entity;

use App\Enum\UserStatusEnum;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'bzowl_user')]
class UserEntity implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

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
     * This is where we store the permissions we got from our Authenticator.
     * We store them as JSON, so we can keep a simple list like
     * ['allow_edit_static_pages', 'allow_add_news']
     */
    #[ORM\Column(type: Types::JSON)]
    private array $permissions = [];

    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column(type: Types::STRING, enumType: UserStatusEnum::class)]
    public UserStatusEnum $status = UserStatusEnum::ACTIVE;

    #[ORM\ManyToOne(targetEntity: TeamEntity::class, inversedBy: 'members')]
    public ?TeamEntity $team = null;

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

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        return $this->roles;
    }

    public function setRoles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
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

}
