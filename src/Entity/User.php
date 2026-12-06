<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity(fields: ['email'], message: 'auth.error.email_taken')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email = '';

    #[ORM\Column(length: 80)]
    private string $name = '';

    #[ORM\Column]
    private string $password = '';

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column(length: 5)]
    private string $locale = 'pl';

    #[ORM\Column(length: 2)]
    private string $tempUnit = 'C';

    #[ORM\Column(length: 4)]
    private string $windUnit = 'kmh';

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $turtleName = null;

    #[ORM\Column(length: 20)]
    private string $turtleColor = 'green';

    #[ORM\Column]
    private bool $isBlocked = false;

    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $apiKeyHash = null;

    #[ORM\Column(length: 12, nullable: true)]
    private ?string $apiKeyPrefix = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, City> */
    #[ORM\ManyToMany(targetEntity: City::class)]
    #[ORM\JoinTable(name: 'user_favorite_city')]
    private Collection $favoriteCities;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->favoriteCities = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function isAdmin(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    /** Nadaje albo odbiera rolę administratora (WF-26, WF-36). */
    public function setAdmin(bool $admin): static
    {
        $roles = array_values(array_diff($this->roles, ['ROLE_ADMIN']));
        if ($admin) {
            $roles[] = 'ROLE_ADMIN';
        }
        $this->roles = $roles;

        return $this;
    }

    /**
     * Symfony przy każdym żądaniu porównuje użytkownika z sesji ($this) z aktualnym z bazy ($user).
     * Jeśli administrator zablokował konto, zmienił mu rolę albo zmieniło się hasło,
     * sesja przestaje być ważna i użytkownik zostaje wylogowany (WF-36).
     */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && !$user->isBlocked()
            && $user->getUserIdentifier() === $this->getUserIdentifier()
            && $user->getPassword() === $this->getPassword()
            && $user->getRoles() === $this->getRoles();
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getTempUnit(): string
    {
        return $this->tempUnit;
    }

    public function setTempUnit(string $tempUnit): static
    {
        $this->tempUnit = $tempUnit;

        return $this;
    }

    public function getWindUnit(): string
    {
        return $this->windUnit;
    }

    public function setWindUnit(string $windUnit): static
    {
        $this->windUnit = $windUnit;

        return $this;
    }

    public function getTurtleName(): ?string
    {
        return $this->turtleName;
    }

    public function setTurtleName(?string $turtleName): static
    {
        $this->turtleName = $turtleName;

        return $this;
    }

    public function getTurtleColor(): string
    {
        return $this->turtleColor;
    }

    public function setTurtleColor(string $turtleColor): static
    {
        $this->turtleColor = $turtleColor;

        return $this;
    }

    public function isBlocked(): bool
    {
        return $this->isBlocked;
    }

    public function setIsBlocked(bool $isBlocked): static
    {
        $this->isBlocked = $isBlocked;

        return $this;
    }

    public function getApiKeyHash(): ?string
    {
        return $this->apiKeyHash;
    }

    public function setApiKeyHash(?string $apiKeyHash): static
    {
        $this->apiKeyHash = $apiKeyHash;

        return $this;
    }

    public function getApiKeyPrefix(): ?string
    {
        return $this->apiKeyPrefix;
    }

    public function setApiKeyPrefix(?string $apiKeyPrefix): static
    {
        $this->apiKeyPrefix = $apiKeyPrefix;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, City> */
    public function getFavoriteCities(): Collection
    {
        return $this->favoriteCities;
    }

    public function addFavoriteCity(City $city): static
    {
        if (!$this->favoriteCities->contains($city)) {
            $this->favoriteCities->add($city);
        }

        return $this;
    }

    public function removeFavoriteCity(City $city): static
    {
        $this->favoriteCities->removeElement($city);

        return $this;
    }
}
