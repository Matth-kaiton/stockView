<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Product;
use App\Exception\ProductHasMovementsException;
use App\Repository\StockMovementRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** @implements ProcessorInterface<Product, mixed> */
final class ProductDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private ProcessorInterface $removeProcessor,
        private StockMovementRepository $movements,
    ) {
    }

    /** @param Product $data */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($this->movements->count(['product' => $data]) > 0) {
            throw new ProductHasMovementsException(\sprintf('Impossible de supprimer "%s" : il a des mouvements de stock. Archivez-le à la place.', $data->getSku()));
        }

        return $this->removeProcessor->process($data, $operation, $uriVariables, $context);
    }
}
