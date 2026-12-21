<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UserStatusEnum;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'bzowl_user')]
class UserEntity implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const int USERNAME_MAX_LENGTH = 180;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(name: 'external_id', type: Types::STRING, length: 50, nullable: true)]
    public ?string $bzbbId = null;

    // this is a "call sign" of a player
    #[ORM\Column(name: 'username', type: Types::STRING, length: self::USERNAME_MAX_LENGTH, unique: true)]
    public ?string $username = null;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    public ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $lastLoginAt = null;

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

    /**
     * Free text from before players picked a country from a list. Kept until
     * the values the country migration could not match have been reviewed.
     */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $location = null;

    /** Two-letter ISO country code, e.g. "DK" for Denmark. */
    #[ORM\Column(type: Types::STRING, length: 2, nullable: true, options: ['fixed' => true])]
    public ?string $country = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    public ?string $timezone = null;

    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    public string $description = '';

    #[ORM\Column(type: Types::TEXT, nullable: false, options: ['default' => ''])]
    public string $adminComments = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $avatarFilename = null;

    public function __construct()
    {
        $now = new DateTimeImmutable();
        $this->createdAt = $now;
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

    public function isTeamOwner(TeamEntity $team): bool
    {
        if (!$team->owner) {
            return false;
        }

        return $this->id === $team->owner->id;
    }

    /**
     * Symfony asks on every request whether the session's user still matches
     * the database, and signs out on "no". Deleting or disabling an account
     * ends its open sessions this way; a new name or role does as before.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $user->status === UserStatusEnum::ACTIVE
            && $user->username === $this->username
            && $user->roles == $this->roles;
    }

    /** Such a player cannot leave: an active team always has a captain (docs/domain/teams.md). */
    public function isCaptainOfActiveTeam(): bool
    {
        return $this->team !== null && !$this->team->isDeactivated && $this->isTeamOwner($this->team);
    }

    public function isMember(TeamEntity $team): bool
    {
        return $team->members->contains($this);
    }
}
