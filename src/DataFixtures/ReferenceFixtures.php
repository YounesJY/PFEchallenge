<?php

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Données de référence : les deux sites, l'arbre des catégories, les formules.
 */
final class ReferenceFixtures extends Fixture
{
    public const SITE_CENTRE = 'site-centre';
    public const SITE_NORD = 'site-nord';

    public function load(ObjectManager $manager): void
    {
        $centre = (new Site())
            ->setCode('MED-CENTRE')
            ->setName('Médiathèque du Centre')
            ->setAddressLine('12 rue des Écoles')
            ->setPostalCode('69001')
            ->setCity('Lyon')
            ->setPhone('04 72 00 11 22')
            ->setEmail('centre@mediatheque.test');
        $manager->persist($centre);
        $this->addReference(self::SITE_CENTRE, $centre);

        $nord = (new Site())
            ->setCode('MED-NORD')
            ->setName('Médiathèque du Nord')
            ->setAddressLine('45 avenue de la Gare')
            ->setPostalCode('69100')
            ->setCity('Villeurbanne')
            ->setPhone('04 78 00 33 44')
            ->setEmail('nord@mediatheque.test');
        $manager->persist($nord);
        $this->addReference(self::SITE_NORD, $nord);

        $tree = [
            'litterature' => ['Littérature', [
                'roman' => 'Roman',
                'policier' => 'Policier et thriller',
                'science-fiction' => 'Science-fiction',
                'fantasy' => 'Fantasy',
                'classique' => 'Classiques',
            ]],
            'bande-dessinee' => ['Bande dessinée', [
                'bd-franco-belge' => 'Franco-belge',
                'manga' => 'Manga',
                'comics' => 'Comics',
            ]],
            'jeunesse' => ['Jeunesse', [
                'album' => 'Album jeunesse',
                'conte' => 'Conte',
            ]],
            'documentaire' => ['Documentaire', [
                'histoire' => 'Histoire',
                'sciences' => 'Sciences',
                'philosophie' => 'Philosophie',
                'art' => 'Art',
            ]],
            'cinema' => ['Cinéma', [
                'cinema-francais' => 'Cinéma français',
                'cinema-etranger' => 'Cinéma étranger',
                'cinema-documentaire' => 'Documentaire cinématographique',
            ]],
        ];

        foreach ($tree as $parentSlug => [$parentName, $children]) {
            $parent = (new Category())->setSlug($parentSlug)->setName($parentName);
            $manager->persist($parent);
            $this->addReference('category-'.$parentSlug, $parent);

            foreach ($children as $slug => $name) {
                $child = (new Category())->setSlug($slug)->setName($name)->setParent($parent);
                $manager->persist($child);
                $this->addReference('category-'.$slug, $child);
            }
        }

        $plans = [
            ['JEUNE', 'Jeunesse', 3, 14, 1, 14, 2, '10.00', 'Moins de 16 ans.'],
            ['ADULTE', 'Adulte', 5, 21, 1, 14, 3, '25.00', 'Formule standard.'],
            ['ETUDIANT', 'Étudiant', 5, 28, 2, 14, 3, '15.00', 'Sur présentation de la carte.'],
            ['PREMIUM', 'Premium', 10, 30, 3, 21, 6, '45.00', 'Prêts et réservations élargis.'],
        ];

        foreach ($plans as [$code, $name, $maxLoans, $loanDays, $maxRenewals, $renewalDays, $maxHold, $fee, $description]) {
            $plan = (new SubscriptionPlan())
                ->setCode($code)
                ->setName($name)
                ->setDescription($description)
                ->setMaxConcurrentLoans($maxLoans)
                ->setLoanDurationDays($loanDays)
                ->setMaxRenewals($maxRenewals)
                ->setRenewalDurationDays($renewalDays)
                ->setMaxConcurrentReservations($maxHold)
                ->setAnnualFee($fee);
            $manager->persist($plan);
        }

        $manager->flush();
    }
}
