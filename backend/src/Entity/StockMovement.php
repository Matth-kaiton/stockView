<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use App\Enum\MovementType;
use App\Repository\StockMovementRepository;
use App\State\StockMovementProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: StockMovementRepository::class)]
#[ApiResource(
    operations: [
        new Get(requirements: ['id' => '\d{1,9}']),
        new GetCollection(),
        new Post(processor: StockMovementProcessor::class),
        new GetCollection(
            uriTemplate: '/products/{productId}/stock_movements',
            uriVariables: ['productId' => new Link(fromClass: Product::class, toProperty: 'product')],
            requirements: ['productId' => '\d{1,9}'],
        ),
    ],
    normalizationContext: ['groups' => ['movement:read']],
    denormalizationContext: ['groups' => ['movement:write']],
    order: ['createdAt' => 'DESC', 'id' => 'DESC'],
)]
class StockMovement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['movement:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['movement:read', 'movement:write'])]
    private ?Product $product = null;

    #[ORM\Column(enumType: MovementType::class)]
    #[Assert\NotNull]
    #[Groups(['movement:read', 'movement:write'])]
    private ?MovementType $type = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(2147483647)]
    #[Groups(['movement:read', 'movement:write'])]
    private int $quantity = 0;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['movement:read', 'movement:write'])]
    private ?string $reason = null;

    #[ORM\Column]
    #[Groups(['movement:read'])]
    private int $delta = 0;

    #[ORM\Column]
    #[Groups(['movement:read'])]
    private \DateTimeImmutable $createdAt;

    // no Assert\NotNull: the processor sets the user after validation
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['movement:read'])]
    private ?User $user = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if (null === $this->product || null === $this->type) {
            return;
        }
        if (MovementType::ADJUSTMENT !== $this->type && 0 === $this->quantity) {
            $context->buildViolation('La quantité doit être supérieure à 0.')->atPath('quantity')->addViolation();
        }
        if (MovementType::ADJUSTMENT === $this->type && '' === trim((string) $this->reason)) {
            $context->buildViolation('Le motif est obligatoire pour un ajustement.')->atPath('reason')->addViolation();
        }
        if ($this->product->isArchived()) {
            $context->buildViolation('Produit archivé : aucun mouvement possible.')->atPath('product')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(Product $product): static
    {
        $this->product = $product;

        return $this;
    }

    public function getType(): ?MovementType
    {
        return $this->type;
    }

    public function setType(MovementType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    public function getDelta(): int
    {
        return $this->delta;
    }

    public function setDelta(int $delta): static
    {
        $this->delta = $delta;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }
}
