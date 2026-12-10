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

        // [nom, description, prix, seuil d'alerte, quantité entrée, quantité sortie (1 produit sur 3)] ; catégorie tournante (index % 4)
        $items = [
            ['Logitech MX Master 3S', 'Souris sans fil ergonomique, 8000 DPI, USB-C.', '109.99', 5, 18, 0],
            ['Agrafeuse Rapid S27', 'Agrafeuse de bureau, capacité 20 feuilles, agrafes 24/6.', '14.90', 5, 12, 0],
            ['Fauteuil de bureau Steelcase Series 1', 'Siège ergonomique réglable, accoudoirs 4D.', '529.00', 5, 8, 2],
            ['Papier Clairefontaine Clairalfa A4 80 g', 'Ramette de 500 feuilles blanches.', '6.49', 20, 60, 0],
            ['Clavier Logitech K120', 'Clavier filaire USB, AZERTY, résistant aux éclaboussures.', '14.99', 10, 25, 0],
            ['Calculatrice Casio FX-92 Collège', 'Calculatrice scientifique, 2 lignes, mode tableau.', '21.90', 5, 15, 3],
            ['Caisson mobile 3 tiroirs', 'Caisson métallique gris anthracite, serrure centralisée.', '149.00', 5, 6, 0],
            ['Cartouche HP 305 noir', 'Cartouche d\'encre d\'origine, environ 120 pages.', '12.99', 10, 30, 0],
            ['Écran Dell P2425H 24 pouces', 'Moniteur Full HD IPS, USB-C, pied réglable en hauteur.', '189.00', 5, 6, 4],
            ['Classeur à levier Exacompta A4', 'Dos de 80 mm, carton recouvert de polypropylène.', '4.20', 15, 40, 0],
            ['Bureau assis-debout 140 x 70 cm', 'Plateau blanc, piétement électrique double moteur.', '459.00', 3, 4, 0],
            ['Toner Brother TN-2420', 'Toner noir haute capacité, environ 3000 pages.', '64.90', 5, 9, 3],
            ['Webcam Logitech C920', 'Webcam Full HD 1080p, micro stéréo intégré.', '79.99', 5, 4, 0],
            ['Stylos BIC Cristal bleu (boîte de 50)', 'Stylos bille pointe moyenne 1 mm.', '11.50', 10, 35, 0],
            ['Armoire à rideaux 100 x 198 cm', 'Armoire métallique, 4 tablettes, fermeture à clé.', '389.00', 2, 3, 1],
            ['Post-it Super Sticky 76 x 76 mm (lot de 12)', 'Notes repositionnables jaunes, 90 feuilles par bloc.', '18.90', 10, 24, 0],
            ['Disque SSD Samsung 990 EVO 1 To', 'SSD NVMe M.2 PCIe 4.0.', '89.99', 5, 14, 0],
            ['Massicot Dahle 508', 'Rogneuse A4, coupe 15 feuilles.', '129.00', 2, 5, 2],
            ['Lampe de bureau LED Unilux', 'Lampe articulée, intensité variable.', '49.90', 5, 9, 0],
            ['Enveloppes La Couronne C5 (boîte de 500)', 'Enveloppes blanches 162 x 229 mm, fermeture autoadhésive.', '34.90', 5, 11, 0],
            ['Casque Jabra Evolve2 40', 'Micro-casque filaire USB-A, stéréo.', '99.00', 5, 8, 5],
            ['Destructeur de documents Fellowes 79Ci', 'Coupe croisée, 16 feuilles, corbeille de 23 litres.', '279.00', 2, 4, 0],
            ['Chaise visiteur empilable', 'Chaise coque polypropylène, piétement chromé.', '59.00', 10, 30, 0],
            ['Rouleaux d\'essuie-mains Tork (colis de 6)', 'Rouleaux à dévidage central, 2 plis.', '42.50', 5, 20, 6],
            ['Station d\'accueil Dell WD19S', 'Dock USB-C, 2 sorties vidéo, Ethernet, 130 W.', '179.00', 3, 8, 0],
            ['Corbeilles à courrier Han (lot de 5)', 'Corbeilles empilables A4 noires.', '17.90', 5, 10, 0],
            ['Tableau blanc magnétique 120 x 90 cm', 'Surface laquée, cadre aluminium, auget inclus.', '89.00', 2, 6, 3],
            ['Piles Duracell AA (lot de 24)', 'Piles alcalines LR6.', '19.90', 5, 0, 0],
            ['Clé USB SanDisk Ultra 64 Go', 'Clé USB 3.0, jusqu\'à 130 Mo/s.', '9.99', 10, 0, 0],
            ['Perforateur Leitz 5008', 'Perforateur 2 trous, capacité 30 feuilles.', '24.90', 3, 6, 0],
        ];

        foreach ($items as $index => [$name, $description, $price, $threshold, $in, $out]) {
            $i = $index + 1;
            $product = (new Product())
                ->setSku(\sprintf('SKU-%03d', $i))
                ->setName($name)
                ->setDescription($description)
                ->setPrice($price)
                ->setAlertThreshold($threshold)
                ->setCategory($categories[$index % \count($categories)]);
            $manager->persist($product);

            // SKU-028 et SKU-029 : aucun mouvement, donc en rupture
            if (28 === $i || 29 === $i) {
                continue;
            }
            // La quantité ne vient que des mouvements : stock et historique restent cohérents.
            $this->move($manager, $product, $admin, MovementType::IN, $in);
            if ($i <= 27 && 0 === $i % 3) {
                $this->move($manager, $product, $admin, MovementType::OUT, $out);
            }
            if (5 === $i) {
                $this->move($manager, $product, $admin, MovementType::ADJUSTMENT, 22, 'Inventaire');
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
