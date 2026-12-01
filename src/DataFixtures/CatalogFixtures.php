<?php

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Entity\Work;
use App\Entity\WorkContribution;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Enum\ContributorKind;
use App\Enum\MediaType;
use App\Enum\WorkContributionRole;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Catalogue à trois niveaux : ~300 œuvres, ~450 éditions, ~700 exemplaires.
 * Volumétrie volontairement réduite (le sujet demande « quelques centaines »).
 */
final class CatalogFixtures extends Fixture implements DependentFixtureInterface
{
    private const TARGET_WORKS = 300;
    private const TARGET_COPIES = 700;

    /** Répartition des œuvres par catégorie (somme = TARGET_WORKS). */
    private const DISTRIBUTION = [
        'roman' => 50,
        'policier' => 25,
        'science-fiction' => 22,
        'fantasy' => 14,
        'classique' => 18,
        'bd-franco-belge' => 38,
        'manga' => 30,
        'comics' => 14,
        'album' => 18,
        'conte' => 10,
        'histoire' => 8,
        'sciences' => 8,
        'philosophie' => 6,
        'art' => 5,
        'cinema-francais' => 17,
        'cinema-etranger' => 12,
        'cinema-documentaire' => 5,
    ];

    /** @var array<string, list<string>> */
    private const TITLES = [
        'roman' => [
            'Les Misérables', 'Germinal', 'L’Assommoir', 'Au bonheur des dames', 'Madame Bovary',
            'L’Éducation sentimentale', 'Le Rouge et le Noir', 'La Chartreuse de Parme',
            'Le Père Goriot', 'Illusions perdues', 'Voyage au bout de la nuit', 'Mort à crédit',
            'L’Écume des jours', 'La Nausée', 'Les Mots', 'Le Deuxième Sexe', 'Le Grand Meaulnes',
            'Boule de suif', 'Pierre et Jean', 'Bel-Ami', 'Les Thibault', 'Jean-Christophe',
            'Sido', 'La Porte étroite', 'L’Immoraliste', 'La Condition humaine', 'L’Espoir',
            'Le Silence de la mer', 'Les Mandarins', 'Mémoires d’une jeune fille rangée',
            'Moderato cantabile', 'Le Ravissement de Lol V. Stein', 'Enfance', 'Les Années',
            'La Place', 'Une femme', 'L’Événement', 'Le Quai de Ouistreham', 'La Vie devant soi',
            'Monsieur Ibrahim et les fleurs du Coran', 'Rue des Boutiques obscures', 'Dora Bruder',
            'Le Procès-verbal', 'Désert', 'La Route des Flandres', 'Histoire', 'L’Acacia',
            'Le Chercheur d’or', 'La Quarantaine', 'Les Géants',
        ],
        'policier' => [
            'L’Affaire Saint-Fiacre', 'Maigret et le clochard', 'La Tête d’un homme',
            'Le Chien jaune', 'La Chambre bleue', 'L’Homme qui regardait passer les trains',
            'Le Grand Sommeil', 'Adieu, ma jolie', 'La Dame du lac', 'Le Faucon maltais',
            'La Clé de verre', 'Double Indemnité', 'Le Dahlia noir', 'L.A. Confidential',
            'Mystic River', 'La Vérité sur l’affaire Harry Quebert', 'Le Livre des Baltimore',
            'La Fille de Brooklyn', 'Robe de marié', 'Métro 2033', 'Le Serment des limbes',
            'La Forêt des ombres', 'Gataca', 'La Mémoire fantôme', 'Le Front russe',
            'La Ligne noire', 'Le Syndrome E', 'Les Rivières pourpres', 'Le Concile de pierre',
        ],
        'science-fiction' => [
            'Vingt Mille Lieues sous les mers', 'Voyage au centre de la Terre',
            'De la Terre à la Lune', 'Les Cinq Cents Millions de la Bégum', 'Ravage',
            'Le Voyageur imprudent', 'Le Meilleur des mondes', '1984', 'La Ferme des animaux',
            'Fahrenheit 451', 'Les Chroniques martiennes', 'Dune', 'Le Messie de Dune',
            'Fondation', 'Fondation et Empire', 'Seconde Fondation', 'Les Robots',
            'Le Cycle de Hain', 'La Main gauche de la nuit', 'Les Dépossédés',
            'Hypérion', 'La Chute d’Hypérion', 'Le Problème des trois corps',
            'La Forêt sombre', 'L’Humanité divisée', 'Carbone modifié', 'Altered Carbon',
            'Les Étoiles, ma destination', 'La Machine à explorer le temps', 'La Guerre des mondes',
        ],
        'fantasy' => [
            'Le Seigneur des anneaux', 'La Communauté de l’anneau', 'Les Deux Tours',
            'Le Retour du roi', 'Bilbo le Hobbit', 'Le Silmarillion', 'Les Contes perdus',
            'Le Trône de fer', 'La Bataille des rois', 'L’Épée de feu', 'Les Noces pourpres',
            'La Danse des dragons', 'Conan le Cimmérien', 'Le Cycle de Terremer',
            'Les Neuf Princes d’Ambre', 'Les Fusils d’Avalon',
        ],
        'classique' => [
            'L’Iliade', 'L’Odyssée', 'L’Énéide', 'Les Métamorphoses', 'L’Enfer',
            'Le Décaméron', 'Don Quichotte', 'Gargantua', 'Pantagruel', 'Les Essais',
            'Les Pensées', 'Les Caractères', 'Le Cid', 'Phèdre', 'Andromaque',
            'Britannicus', 'Bérénice', 'Le Misanthrope', 'Tartuffe', 'L’Avare',
        ],
        'bd-franco-belge' => [
            'Astérix le Gaulois', 'Astérix — La Serpe d’or', 'Astérix — Le Tour de Gaule',
            'Astérix et Cléopâtre', 'Tintin au pays des Soviets', 'Tintin au Congo',
            'Tintin — Le Sceptre d’Ottokar', 'Tintin — Objectif Lune', 'Tintin au Tibet',
            'Tintin et les Picaros', 'Lucky Luke — La Diligence', 'Lucky Luke — Les Dalton',
            'Lucky Luke — Le Juge', 'Blake et Mortimer — Le Secret de l’Espadon',
            'Blake et Mortimer — Le Mystère de la Grande Pyramide',
            'Thorgal — L’Enfant des étoiles', 'Thorgal — Les Trois Vieillards du pays d’Aran',
            'XIII — Le Jour du soleil noir', 'XIII — Là où va l’Indien',
            'Lanfeust de Troy', 'Lanfeust des étoiles', 'Les Schtroumpfs — Le Schtroumpfissime',
            'Boule et Bill — Tel Boule, tel Bill', 'Spirou — Le Marsupilami',
            'Gaston Lagaffe — Gala de gaffes', 'Le Chat — Tome 1', 'Michel Vaillant — Le Grand Défi',
            'Valérian — L’Empire des mille planètes', 'Le Génie des alpages',
            'Les Tuniques bleues — La Jeunesse de Blueberry', 'Yoko Tsuno — Le Trio de l’étrange',
            'Aquablue', 'Aria', 'Sillage', 'Le Décalogue', 'Les Passagers du vent',
            'Le Chat du rabbin', 'Quai d’Orsay', 'Blast',
        ],
        'manga' => [
            'Akira — Tome 1', 'Akira — Tome 2', 'Akira — Tome 3', 'Dragon Ball — Tome 1',
            'Dragon Ball — Tome 10', 'Dragon Ball Z — Tome 1', 'One Piece — Tome 1',
            'One Piece — Tome 50', 'Naruto — Tome 1', 'Naruto — Tome 30', 'Berserk — Tome 1',
            'Berserk — Tome 20', 'Death Note — Tome 1', 'Death Note — Tome 6',
            'Vinland Saga — Tome 1', 'Vinland Saga — Tome 12', 'Monster — Tome 1',
            'Monster — Tome 9', '20th Century Boys — Tome 1', 'Fullmetal Alchemist — Tome 1',
            'Nausicaä — Tome 1', 'L’Attaque des Titans — Tome 1', 'Demon Slayer — Tome 1',
            'My Hero Academia — Tome 1', 'Hajime no Ippo — Tome 1', 'Pluto — Tome 1',
            'Gunnm — Tome 1', 'Gantz — Tome 1', 'Blame! — Tome 1', 'Slam Dunk — Tome 1',
            'City Hunter — Tome 1', 'Cat’s Eye — Tome 1',
        ],
        'comics' => [
            'Watchmen', 'Batman — The Dark Knight Returns', 'Maus', 'Persepolis',
            'Sandman — Préludes et Nocturnes', 'Hellboy — Le Réveil du démon',
            'X-Men — Le Protocole Zéro', 'Spider-Man — La Naissance de Venom',
            'The Walking Dead — Tome 1', 'Saga — Tome 1', 'Sin City', '300',
            'V pour Vendetta', 'From Hell', 'Preacher — Tome 1', 'Transmetropolitan',
        ],
        'album' => [
            'Le Petit Prince', 'Max et les maximonstres', 'La Chenille qui fait des trous',
            'Où est la maison de mon ami ?', 'Le Grand Voyage de Monsieur Papier',
            'Les Trois Brigands', 'Le Géant de Zeralda', 'Croqu’en jambe',
            'Bébés chouettes', 'Une histoire sombre, très sombre', 'Le Tunnel',
            'La Chasse à l’ours', 'Le Loup est revenu', 'Je veux mon chapeau',
            'La Boîte à petits bonheurs', 'Petit-Bleu et Petit-Jaune',
            'Un jour, un loup', 'L’Arbre généreux',
        ],
        'conte' => [
            'Les Contes de ma mère l’Oye', 'Les Frères Grimm — Contes', 'Le Petit Chaperon rouge',
            'Cendrillon', 'La Belle au bois dormant', 'Le Chat botté', 'Peau d’Âne',
            'Les Mille et Une Nuits', 'Aladin ou la Lampe merveilleuse', 'Le Vaillant Petit Tailleur',
        ],
        'histoire' => [
            'Histoire de France', 'Les Grandes Civilisations', 'La Seconde Guerre mondiale',
            'Atlas des empires', 'Le Moyen Âge expliqué', 'La Révolution française',
            'Les Routes de la soie', 'Mémoires d’outre-tombe',
        ],
        'sciences' => [
            'Le Cerveau humain', 'L’Univers observable', 'La Théorie de l’évolution',
            'Physique quantique pour tous', 'Les Mathématiques du quotidien',
            'Le Climat en questions', 'Génétique et société', 'Une brève histoire du temps',
        ],
        'philosophie' => [
            'Introduction à la philosophie', 'Les Stoïciens', 'La République', 'Éthique à Nicomaque',
            'Le Discours de la méthode', 'Critique de la raison pure',
        ],
        'art' => [
            'Histoire de l’art', 'Les Impressionnistes', 'L’Art de la Renaissance',
            'Picasso, année par année', 'Les Chefs-d’œuvre du Louvre',
        ],
        'cinema-francais' => [
            'Les Enfants du paradis', 'La Grande Vadrouille', 'Les Tontons flingueurs',
            'Le Fabuleux Destin d’Amélie Poulain', 'Intouchables', 'La Haine', 'Le Samouraï',
            'Rififi', 'Ascenseur pour l’échafaud', 'Les Quatre Cents Coups', 'À bout de souffle',
            'Hiroshima mon amour', 'Le Mépris', 'Playtime', 'Mon oncle',
            'Les Vacances de Monsieur Hulot', 'Le Salaire de la peur', 'Le Corbeau',
        ],
        'cinema-etranger' => [
            'Princesse Mononoke', 'Le Voyage de Chihiro', 'Les Sept Samouraïs', 'Rashômon',
            '2001, l’Odyssée de l’espace', 'Barry Lyndon', 'Eraserhead', 'Mulholland Drive',
            'Chungking Express', 'Tout sur ma mère', 'Huit et demi', 'La Dolce Vita', 'Le Guépard',
        ],
        'cinema-documentaire' => [
            'Le Cinéma muet', 'Nouvelle Vague, mode d’emploi', 'Les Maîtres de la photographie',
            'La Musique du film', 'Le Montage au cinéma',
        ],
    ];

    /** @var array<string, list<string>> */
    private const AUTHORS = [
        'roman' => [
            'Victor Hugo', 'Émile Zola', 'Gustave Flaubert', 'Stendhal', 'Honoré de Balzac',
            'Louis-Ferdinand Céline', 'Boris Vian', 'Jean-Paul Sartre', 'Simone de Beauvoir',
            'Alain-Fournier', 'Guy de Maupassant', 'Romain Rolland', 'André Gide',
            'André Malraux', 'Vercors', 'Marguerite Duras', 'Annie Ernaux', 'Romain Gary',
            'Patrick Modiano', 'J.M.G. Le Clézio',
        ],
        'policier' => [
            'Georges Simenon', 'Raymond Chandler', 'Dashiell Hammett', 'James Ellroy',
            'Dennis Lehane', 'Joël Dicker', 'Pierre Lemaitre', 'Franck Thilliez',
            'Maxime Chattam', 'Jean-Christophe Grangé', 'Fred Vargas', 'Didier Daeninckx',
            'Thierry Jonquet', 'Caryl Férey',
        ],
        'science-fiction' => [
            'Jules Verne', 'René Barjavel', 'Aldous Huxley', 'George Orwell', 'Ray Bradbury',
            'Frank Herbert', 'Isaac Asimov', 'Ursula K. Le Guin', 'Dan Simmons', 'Liu Cixin',
            'Richard Morgan', 'H.G. Wells', 'Philip K. Dick', 'Arthur C. Clarke',
        ],
        'fantasy' => [
            'J.R.R. Tolkien', 'George R.R. Martin', 'Robert E. Howard', 'Ursula K. Le Guin',
            'Roger Zelazny', 'Robin Hobb',
        ],
        'classique' => [
            'Homère', 'Virgile', 'Ovide', 'Dante Alighieri', 'Boccace', 'Miguel de Cervantès',
            'François Rabelais', 'Michel de Montaigne', 'Blaise Pascal', 'Jean de La Bruyère',
            'Pierre Corneille', 'Jean Racine', 'Molière',
        ],
        'bd-franco-belge' => [
            'René Goscinny', 'Albert Uderzo', 'Hergé', 'Morris', 'André Franquin', 'Peyo',
            'Jean Roba', 'Jean Van Hamme', 'Grzegorz Rosinski', 'Régis Loisel', 'Jacques Tardi',
            'Enki Bilal', 'Pierre Christin', 'Jean-Claude Mézières', 'Marcel Gotlib', 'Zep',
            'Frank Margerin', 'Roger Leloup', 'Olivier Vatine', 'Philippe Buchet',
        ],
        'manga' => [
            'Katsuhiro Otomo', 'Akira Toriyama', 'Eiichirō Oda', 'Masashi Kishimoto',
            'Kentaro Miura', 'Tsugumi Ōba', 'Takeshi Obata', 'Makoto Yukimura', 'Naoki Urasawa',
            'Hiromu Arakawa', 'Hayao Miyazaki', 'Hajime Isayama', 'Koyoharu Gotōge',
            'Kōhei Horikoshi', 'George Morikawa', 'Yukito Kishiro', 'Yasuhiro Nightow',
            'Takehiko Inoue', 'Tsukasa Hōjō',
        ],
        'comics' => [
            'Alan Moore', 'Frank Miller', 'Art Spiegelman', 'Marjane Satrapi', 'Neil Gaiman',
            'Mike Mignola', 'Chris Claremont', 'David Michelinie', 'Robert Kirkman',
            'Brian K. Vaughan', 'Frank Miller', 'Eddie Campbell', 'Garth Ennis', 'Warren Ellis',
        ],
        'album' => [
            'Antoine de Saint-Exupéry', 'Maurice Sendak', 'Eric Carle', 'Maurice Sendak',
            'Tomi Ungerer', 'Anthony Browne', 'Geoffroy de Pennart', 'Martin Waddell',
            'Ruth Brown', 'Leo Lionni', 'Emily Gravett',
        ],
        'conte' => [
            'Charles Perrault', 'Jacob Grimm', 'Wilhelm Grimm', 'Anonyme',
        ],
        'histoire' => [
            'Fernand Braudel', 'Georges Duby', 'Jacques Le Goff', 'Mona Ozouf',
            'Pierre Nora', 'François Furet',
        ],
        'sciences' => [
            'Stephen Hawking', 'Hubert Reeves', 'Jean-Pierre Changeux', 'Étienne Klein',
            'Cédric Villani', 'Richard Dawkins', 'James Gleick',
        ],
        'philosophie' => [
            'Platon', 'Aristote', 'René Descartes', 'Emmanuel Kant', 'Friedrich Nietzsche',
            'Hannah Arendt',
        ],
        'art' => [
            'Ernst Gombrich', 'Daniel Arasse', 'Françoise Cachin', 'Pierre Rosenberg',
        ],
        'cinema-francais' => [
            'Marcel Carné', 'Gérard Oury', 'Georges Lautner', 'Jean-Pierre Jeunet',
            'Olivier Nakache', 'Mathieu Kassovitz', 'Jean-Pierre Melville', 'Jules Dassin',
            'Louis Malle', 'François Truffaut', 'Jean-Luc Godard', 'Alain Resnais',
            'Jacques Tati', 'Henri-Georges Clouzot', 'Henri Verneuil',
        ],
        'cinema-etranger' => [
            'Hayao Miyazaki', 'Akira Kurosawa', 'Stanley Kubrick', 'David Lynch',
            'Wong Kar-wai', 'Pedro Almodóvar', 'Federico Fellini', 'Luchino Visconti',
        ],
        'cinema-documentaire' => [
            'Jean-Luc Godard', 'Serge Daney', 'Raymond Bellour', 'Nicole Brenez',
        ],
    ];

    private const PUBLISHERS = [
        'Gallimard', 'Le Seuil', 'Grasset', 'Flammarion', 'Albin Michel', 'Actes Sud',
        'Éditions de Minuit', 'POL', 'Rivages', 'Folio', 'J’ai lu', 'Pocket',
        'Dupuis', 'Le Lombard', 'Casterman', 'Dargaud', 'Glénat', 'Delcourt', 'Ki-oon',
        'Kana', 'Pika', 'Panini Comics', 'Urban Comics', 'Delcourt', 'Futuropolis',
        'L’École des loisirs', 'Didier Jeunesse', 'Kaléidoscope', 'Nathan',
        'Armand Colin', 'Tallandier', 'Points', 'Odile Jacob', 'Editions B42',
        'Carlotta', 'Potemkine', 'Wild Side', 'Carlotta Films', 'Gaumont',
    ];

    private const LANGUAGES = ['fre', 'fre', 'fre', 'fre', 'fre', 'fre', 'eng', 'jpn', 'ita'];

    private const DVD_CATEGORIES = ['cinema-francais', 'cinema-etranger', 'cinema-documentaire'];

    private int $inventoryCounter = 0;

    public function getDependencies(): array
    {
        return [ReferenceFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        mt_srand(20261201);

        $contributors = $this->createContributors($manager);
        $sites = $manager->getRepository(Site::class)->findAll();
        $centre = $sites[0];

        $works = [];
        /** @var array<string, list<string>> $usedTitles */
        $usedTitles = [];
        /** @var array<string, true> $usedSlugs */
        $usedSlugs = [];
        $index = 0;

        foreach (self::DISTRIBUTION as $categorySlug => $count) {
            $category = $manager->getRepository(Category::class)->findOneBy(['slug' => $categorySlug]);
            \assert(null !== $category);
            $mediaType = $this->mediaTypeFor($categorySlug);
            $authors = self::AUTHORS[$categorySlug] ?? self::AUTHORS['roman'];

            for ($i = 0; $i < $count; ++$i) {
                $title = $this->nextTitle($categorySlug, $usedTitles);
                $work = (new Work())
                    ->setTitle($title)
                    ->setSortTitle($title)
                    ->setSlug($this->uniqueSlug($title, $usedSlugs))
                    ->setMediaType($mediaType)
                    ->setCategory($category)
                    ->setOriginalLanguage($this->pick(self::LANGUAGES))
                    ->setFirstPublicationYear($this->publicationYear($categorySlug))
                    ->setDescription(sprintf(
                        '%s — %s. Notice de démonstration générée pour le catalogue du réseau.',
                        $title,
                        $category->getName()
                    ));

                if (0 === $index % 7) {
                    $work->setSubtitle('édition anniversaire');
                }

                $this->attachContributors($work, $authors, $contributors);

                $manager->persist($work);
                $works[] = $work;

                if (0 === ++$index % 50) {
                    $manager->flush();
                }
            }
        }

        $manager->flush();

        $editions = [];
        foreach ($works as $position => $work) {
            $editionCount = 0 === $position % 3 ? 2 : 1;
            for ($i = 0; $i < $editionCount; ++$i) {
                $edition = $this->createEdition($work, $i);
                $manager->persist($edition);
                $editions[] = $edition;
            }

            if (0 === $position % 100) {
                $manager->flush();
            }
        }

        $manager->flush();

        $copies = $this->createCopies($manager, $editions, $centre);
        $manager->flush();

        printf(
            "[fixtures] %d œuvres, %d éditions, %d exemplaires, %d contributeurs\n",
            \count($works),
            \count($editions),
            $copies,
            \count($contributors)
        );
    }

    /** @param array<string, true> $usedSlugs */
    private function uniqueSlug(string $title, array &$usedSlugs): string
    {
        $base = Work::slugify($title);
        $slug = $base;
        $suffix = 2;

        while (isset($usedSlugs[$slug])) {
            $slug = sprintf('%s-%d', $base, $suffix);
            ++$suffix;
        }

        $usedSlugs[$slug] = true;

        return $slug;
    }

    /** @param array<string, list<string>> $usedTitles */
    private function nextTitle(string $categorySlug, array &$usedTitles): string
    {
        $titles = self::TITLES[$categorySlug];
        $candidates = array_values(array_diff($titles, $usedTitles[$categorySlug] ?? []));

        if ([] !== $candidates) {
            $title = $this->pick($candidates);
            $usedTitles[$categorySlug][] = $title;

            return $title;
        }

        $title = sprintf('%s — Tome %d', $titles[0], \count($usedTitles[$categorySlug]) + 1);
        $usedTitles[$categorySlug][] = $title;

        return $title;
    }

    /** @return array<string, Contributor> */
    private function createContributors(ObjectManager $manager): array
    {
        $contributors = [];

        foreach (self::AUTHORS as $names) {
            foreach ($names as $name) {
                if (isset($contributors[$name])) {
                    continue;
                }

                [$firstName, $lastName] = $this->splitName($name);
                $contributor = (new Contributor())
                    ->setKind(ContributorKind::PERSON)
                    ->setFirstName($firstName)
                    ->setLastName($lastName)
                    ->setDisplayName($name)
                    ->setSortName($lastName.' '.$firstName);

                $manager->persist($contributor);
                $contributors[$name] = $contributor;
            }
        }

        $manager->flush();

        return $contributors;
    }

    /** @param list<string> $authors @param array<string, Contributor> $contributors */
    private function attachContributors(Work $work, array $authors, array $contributors): void
    {
        $count = 1 === mt_rand(0, 3) ? 2 : 1;
        $names = (array) array_rand(array_flip($authors), min($count, \count($authors)));

        foreach (array_values($names) as $position => $name) {
            $contributor = $contributors[$name];

            $contribution = (new WorkContribution())
                ->setWork($work)
                ->setContributor($contributor)
                ->setRole(0 === $position ? WorkContributionRole::AUTHOR : WorkContributionRole::CO_AUTHOR)
                ->setPosition($position);

            $work->getContributions()->add($contribution);
        }
    }

    private function createEdition(Work $work, int $index): Edition
    {
        $year = max(1450, min(2025, ($work->getFirstPublicationYear() ?? 2000) + $index));

        return (new Edition())
            ->setWork($work)
            ->setIsbn13($this->isbn13())
            ->setPublisher($this->pick(self::PUBLISHERS))
            ->setPublicationYear($year)
            ->setLanguage($work->getOriginalLanguage() ?? 'fre')
            ->setPageCount($this->pick([96, 128, 160, 192, 224, 256, 320, 384, 480, 512]))
            ->setBinding($this->pick(['Broché', 'Relié', 'Poche', 'Album cartonné']))
            ->setMetadataSource(null);
    }

    /** @param list<Edition> $editions */
    private function createCopies(ObjectManager $manager, array $editions, Site $centre): int
    {
        $sites = $manager->getRepository(Site::class)->findAll();
        [$centreSite, $nordSite] = $sites;

        $created = 0;
        $index = 0;

        while ($created < self::TARGET_COPIES && [] !== $editions) {
            $edition = $editions[$index % \count($editions)];

            if ($created >= self::TARGET_COPIES) {
                break;
            }

            $site = 0 === $index % 10 ? $nordSite : $centreSite;
            // Un exemplaire sur vingt appartient à l'autre site que celui où il se trouve :
            // le réseau a donc déjà de la circulation à raconter.
            $owningSite = 0 === $index % 20 ? $centreSite : $site;

            $copy = (new Copy())
                ->setEdition($edition)
                ->setSite($site)
                ->setOwningSite($owningSite)
                ->setInventoryCode($this->nextInventoryCode($site))
                ->setLocationCode(sprintf('%s-%02d', $this->pick(['A', 'B', 'C', 'D', 'E']), mt_rand(1, 40)))
                ->setAcquiredAt($this->randomDate(mt_rand(30, 2500)))
                ->setAcquisitionPrice(number_format(mt_rand(800, 3500) / 100, 2, '.', ''));

            $roll = mt_rand(1, 100);
            if ($roll <= 5) {
                $copy->setStatus(CopyStatus::DAMAGED)->setCondition(CopyCondition::POOR)->setIsLoanable(false);
            } elseif ($roll <= 8) {
                $copy->setStatus(CopyStatus::WITHDRAWN)->setIsLoanable(false)->setWithdrawnAt($this->randomDate(mt_rand(1, 400)));
            } elseif ($roll <= 10) {
                $copy->setStatus(CopyStatus::LOST)->setIsLoanable(false);
            } elseif ($roll <= 30) {
                $copy->setCondition(CopyCondition::WORN);
            } elseif ($roll <= 35) {
                $copy->setCondition(CopyCondition::NEW);
            }

            $manager->persist($copy);
            ++$created;
            ++$index;

            if (0 === $created % 100) {
                $manager->flush();
            }
        }

        return $created;
    }

    private function nextInventoryCode(Site $site): string
    {
        ++$this->inventoryCounter;

        return sprintf('%s-%05d', 'MED-CENTRE' === $site->getCode() ? 'C' : 'N', $this->inventoryCounter);
    }

    private function mediaTypeFor(string $categorySlug): MediaType
    {
        if (\in_array($categorySlug, self::DVD_CATEGORIES, true)) {
            return MediaType::DVD;
        }

        if (\in_array($categorySlug, ['bd-franco-belge', 'manga', 'comics', 'album'], true)) {
            return MediaType::COMIC;
        }

        return MediaType::BOOK;
    }

    private function publicationYear(string $categorySlug): int
    {
        $ranges = [
            'classique' => [1600, 1950],
            'cinema-francais' => [1930, 2015],
            'cinema-etranger' => [1950, 2015],
            'cinema-documentaire' => [1960, 2020],
            'manga' => [1975, 2020],
            'comics' => [1960, 2020],
        ];

        [$min, $max] = $ranges[$categorySlug] ?? [1900, 2024];

        return mt_rand($min, $max);
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        if (str_contains($name, ' ')) {
            $parts = explode(' ', $name, 2);

            return [$parts[0], $parts[1]];
        }

        return [$name, ''];
    }

    private function isbn13(): string
    {
        $digits = '978'.str_pad((string) mt_rand(0, 999999999), 9, '0', \STR_PAD_LEFT);
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $digits[$i] * (0 === $i % 2 ? 1 : 3);
        }
        $check = (10 - $sum % 10) % 10;

        return $digits.$check;
    }

    private function randomDate(int $daysAgo): \DateTimeImmutable
    {
        return new \DateTimeImmutable(sprintf('-%d days', $daysAgo));
    }

    /**
     * @template T
     *
     * @param list<T> $values
     *
     * @return T
     */
    private function pick(array $values): mixed
    {
        return $values[array_rand($values)];
    }
}
