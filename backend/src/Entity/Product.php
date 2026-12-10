<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Enum\MovementType;
use App\Exception\InsufficientStockException;
use App\Exception\StockLimitExceededException;
use App\Repository\ProductRepository;
use App\State\ProductDeleteProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['sku'])]
#[ApiResource(
    operations: [
        new Get(requirements: ['id' => '\d{1,9}']),
        new GetCollection(
            order: ['sku' => 'ASC'],
            paginationItemsPerPage: 20,
            parameters: [
                'archived' => new QueryParameter(
                    filter: new ExactFilter(),
                    schema: ['type' => 'boolean'],
                    castToArray: false,
                    castToNativeType: true,
                ),
                // nom et SKU : texte contenu, insensible à la casse (« disque » trouve « Disque 15 Go » et « Disque 150 Go »)
                'name' => new QueryParameter(
                    filter: new PartialSearchFilter(),
                    schema: ['type' => 'string'],
                    castToArray: false,
                ),
                'sku' => new QueryParameter(
                    filter: new PartialSearchFilter(),
                    schema: ['type' => 'string'],
                    castToArray: false,
                ),
                // id(s) de catégorie : ?category=2 ou ?category[]=2&category[]=3
                'category' => new QueryParameter(
                    filter: new ExactFilter(),
                    schema: ['type' => 'array', 'items' => ['type' => 'integer']],
                    castToArray: true,
                    // chaque id : entier de 1 à 9 chiffres, comme les id d'URL (sinon PostgreSQL répondrait 500)
                    constraints: [new Assert\All([new Assert\NotBlank(), new Assert\Regex('/^[1-9]\d{0,8}\z/')])],
                ),
            ],
        ),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Patch(security: "is_granted('ROLE_ADMIN')", requirements: ['id' => '\d{1,9}']),
        new Delete(security: "is_granted('ROLE_ADMIN')", requirements: ['id' => '\d{1,9}'], processor: ProductDeleteProcessor::class),
    ],
    normalizationContext: ['groups' => ['product:read']],
    denormalizationContext: ['groups' => ['product:write']],
)]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['product:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 50)]
    #[Groups(['product:read', 'product:write'])]
    private ?string $sku = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    #[Groups(['product:read', 'product:write'])]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 5000)]
    #[Groups(['product:read', 'product:write'])]
    private ?string $description = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^\d{1,8}(\.\d{1,2})?\z/')]
    #[Groups(['product:read', 'product:write'])]
    private ?string $price = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Groups(['product:read'])]
    private int $quantity = 0;

    #[ORM\Column]
    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(2147483647)]
    #[Groups(['product:read', 'product:write'])]
    private int $alertThreshold = 0;

    #[ORM\Column]
    #[Assert\NotNull]
    #[Groups(['product:read', 'product:write'])]
    private bool $archived = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['product:read', 'product:write'])]
    private ?Category $category = null;

    #[ORM\Column]
    #[Groups(['product:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    #[Groups(['product:read'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSku(): ?string
    {
        return $this->sku;
    }

    public function setSku(string $sku): static
    {
        $this->sku = $sku;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPrice(): ?string
    {
        return $this->price;
    }

    public function setPrice(string $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    /** Applies the movement and returns the stock delta. */
    public function applyMovement(MovementType $type, int $quantity): int
    {
        $target = match ($type) {
            MovementType::IN => $this->quantity + $quantity,
            MovementType::OUT => $this->quantity - $quantity,
            MovementType::ADJUSTMENT => $quantity,
        };
        if ($target < 0) {
            throw new InsufficientStockException(\sprintf('Stock insuffisant pour "%s" : %d disponible(s), %d demandé(s).', $this->sku, $this->quantity, $quantity));
        }
        // the column is a Postgres integer
        if ($target > 2147483647) {
            throw new StockLimitExceededException(\sprintf('Stock maximal dépassé pour "%s" : le stock ne peut pas dépasser 2147483647.', $this->sku));
        }
        $delta = $target - $this->quantity;
        $this->quantity = $target;

        return $delta;
    }

    public function getAlertThreshold(): int
    {
        return $this->alertThreshold;
    }

    public function setAlertThreshold(int $alertThreshold): static
    {
        $this->alertThreshold = $alertThreshold;

        return $this;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): static
    {
        $this->archived = $archived;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
