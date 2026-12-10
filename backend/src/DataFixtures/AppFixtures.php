<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\MovementType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $admin = new User();
        $admin->setEmail('admin@test.fr')->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($this->hasher->hashPassword($admin, 'admin'));
        $manager->persist($admin);

        $user = new User();
        $user->setEmail('user@test.fr')->setRoles([]);
        $user->setPassword($this->hasher->hashPassword($user, 'user'));
        $manager->persist($user);

        $categories = [];
        foreach (['informatique', 'bureautique', 'mobilier', 'consommables'] as $name) {
            $categories[] = $category = (new Category())->setName($name);
            $manager->persist($category);
        }

        $faker = Factory::create('fr_FR');
        for ($i = 1; $i <= 30; ++$i) {
            $product = (new Product())
                ->setSku(\sprintf('SKU-%03d', $i))
                ->setName($faker->words(3, true))
                ->setDescription($faker->sentence())
                ->setPrice(\sprintf('%.2f', $faker->randomFloat(2, 1, 500)))
                ->setAlertThreshold($faker->numberBetween(5, 20))
                ->setCategory($categories[($i - 1) % \count($categories)]);
            $manager->persist($product);

            // SKU-028 et SKU-029 : aucun mouvement, donc en rupture
            if (28 === $i || 29 === $i) {
                continue;
            }
            // La quantité ne vient que des mouvements : stock et historique restent cohérents.
            $this->move($manager, $product, $admin, MovementType::IN, $faker->numberBetween(1, 50));
            if ($i <= 27 && 0 === $i % 3) {
                $this->move($manager, $product, $admin, MovementType::OUT, $faker->numberBetween(1, $product->getQuantity()));
            }
            if (5 === $i) {
                $this->move($manager, $product, $admin, MovementType::ADJUSTMENT, $faker->numberBetween(0, 50), 'Inventaire');
            }
            if (30 === $i) {
                $product->setArchived(true);
            }
        }

        $manager->flush();
    }

    private function move(ObjectManager $manager, Product $product, User $user, MovementType $type, int $quantity, ?string $reason = null): void
    {
        $movement = (new StockMovement())
            ->setProduct($product)
            ->setType($type)
            ->setQuantity($quantity)
            ->setReason($reason)
            ->setUser($user);
        $movement->setDelta($product->applyMovement($type, $quantity));
        $manager->persist($movement);
    }
}
