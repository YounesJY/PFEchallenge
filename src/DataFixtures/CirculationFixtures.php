<?php

namespace App\DataFixtures;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\ImportLog;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CancelReason;
use App\Enum\CopyStatus;
use App\Enum\ImportStatus;
use App\Enum\LoanStatus;
use App\Enum\MemberStatus;
use App\Enum\MetadataSource;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Adhérents, comptes, et circulation : prêts, réservations, transferts, pénalités.
 * Toutes les dates sont relatives à l'instant du chargement.
 */
final class CirculationFixtures extends Fixture implements DependentFixtureInterface
{
    private const TARGET_MEMBERS = 200;
    private const ACTIVE_LOANS = 60;
    private const RETURNED_LOANS = 200;

    private const FIRST_NAMES = [
        'Camille', 'Julien', 'Sophie', 'Mehdi', 'Claire', 'Lucas', 'Amina', 'Thomas',
        'Élodie', 'Nicolas', 'Sarah', 'Antoine', 'Léa', 'Karim', 'Manon', 'Pierre',
        'Inès', 'Guillaume', 'Chloé', 'Rachid', 'Mathilde', 'Hugo', 'Nadia', 'Vincent',
        'Emma', 'Bastien', 'Fatima', 'Olivier', 'Julie', 'Youssef',
    ];

    private const LAST_NAMES = [
        'Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Richard', 'Petit', 'Durand',
        'Leroy', 'Moreau', 'Simon', 'Laurent', 'Lefebvre', 'Michel', 'Garcia', 'David',
        'Bertrand', 'Roux', 'Vincent', 'Fournier', 'Morel', 'Girard', 'André', 'Mercier',
        'Blanc', 'Guerin', 'Boyer', 'Chevalier', 'François', 'Legrand', 'Benali', 'Haddad',
        'Nguyen', 'Da Silva', 'Rossi', 'Kowalski', 'Traoré', 'Diallo', 'Cohen', 'Lopes',
    ];

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function getDependencies(): array
    {
        return [CatalogFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        mt_srand(20261202);

        $sites = $manager->getRepository(Site::class)->findAll();
        $plans = $manager->getRepository(SubscriptionPlan::class)->findAll();
        $members = $this->createMembers($manager, $sites, $plans);

        $activeLoans = $this->createActiveLoans($manager, $members, $sites);
        $returnedLoans = $this->createReturnedLoans($manager, $members, $sites);

        $this->createReservations($manager, $members, $sites, $returnedLoans);
        $this->createTransfers($manager, $sites);
        $penalties = $this->createPenalties($manager, $members, $activeLoans);

        $this->createUsers($manager, $members);
        $this->createImportLogs($manager);

        // Les adhérents suspendus sont ceux qui portent une pénalité active.
        foreach ($penalties as $penalty) {
            if ($penalty->isActiveAt(new \DateTimeImmutable()) && 0 === mt_rand(0, 4)) {
                $penalty->getMember()?->setStatus(MemberStatus::SUSPENDED);
            }
        }

        // Le compte de démonstration reste utilisable en toutes circonstances :
        // abonnement en cours, aucune suspension, prêts non en retard. Sans
        // cela, un tirage malheureux empêcherait de tester réservation et
        // prolongation lors de la visite guidée.
        $demo = $members[0];
        $demo->setSubscriptionStartDate(new \DateTimeImmutable('-2 months'))
            ->setSubscriptionEndDate(new \DateTimeImmutable('+10 months'))
            ->setStatus(MemberStatus::ACTIVE);

        foreach ($penalties as $penalty) {
            if ($penalty->getMember() === $demo && $penalty->isActiveAt(new \DateTimeImmutable())) {
                $penalty->setStatus(PenaltyStatus::WAIVED);
            }
        }

        foreach ($activeLoans as $loan) {
            if ($loan->getMember() === $demo && $loan->isOverdueAt(new \DateTimeImmutable())) {
                $loan->setDueAt(new \DateTimeImmutable('+7 days'));
            }
        }

        $this->createDemoActivity($manager, $demo, $activeLoans);

        $manager->flush();

        printf(
            "[fixtures] %d adhérents, %d prêts en cours, %d prêts passés\n",
            \count($members),
            \count($activeLoans),
            \count($returnedLoans)
        );
    }

    /**
     * Donne au compte de démonstration un prêt en cours et une réservation
     * en attente, pour que l'espace adhérent montre la file et la
     * prolongation dès la première connexion.
     */
    private function createDemoActivity(ObjectManager $manager, Member $demo, array $activeLoans): void
    {
        $now = new \DateTimeImmutable();

        // Le compte de démonstration garde un prêt en cours : on lui affecte
        // un prêt existant plutôt que d'en créer un, pour ne pas gonfler les
        // volumes documentés.
        $loan = null;
        foreach ($activeLoans as $candidate) {
            if ($candidate->getMember() === $demo) {
                $loan = $candidate;
                break;
            }
        }

        if (null === $loan) {
            foreach ($activeLoans as $candidate) {
                if ($candidate->getCopy()?->getSite() === $demo->getHomeSite()) {
                    $loan = $candidate;
                    break;
                }
            }
            $loan ??= $activeLoans[0] ?? null;
            $loan?->setMember($demo);
        }

        if (null !== $loan && $loan->isOverdueAt($now)) {
            $loan->setDueAt($now->modify('+10 days'))->setRenewCount(0);
        }

        $loanedWork = $loan?->getCopy()?->getEdition()?->getWork();
        $site = $demo->getHomeSite() ?? $loan?->getSite();

        foreach ($this->availableCopies($manager) as $copy) {
            $work = $copy->getEdition()?->getWork();
            if (null === $work || $work === $loanedWork || null === $site) {
                continue;
            }

            $manager->persist((new Reservation())
                ->setMember($demo)
                ->setWork($work)
                ->setPickupSite($site)
                ->setPreferredEdition($copy->getEdition())
                ->setStatus(ReservationStatus::PENDING)
                ->setRequestedAt($now->modify('-2 days')));

            return;
        }
    }

    /** @param list<Site> $sites @param list<SubscriptionPlan> $plans @return list<Member> */
    private function createMembers(ObjectManager $manager, array $sites, array $plans): array
    {
        $members = [];

        for ($i = 1; $i <= self::TARGET_MEMBERS; ++$i) {
            $firstName = self::FIRST_NAMES[($i - 1) % \count(self::FIRST_NAMES)];
            $lastName = self::LAST_NAMES[intdiv($i - 1, \count(self::FIRST_NAMES)) % \count(self::LAST_NAMES)];
            $plan = $plans[$i % \count($plans)];
            $start = $this->randomDate(mt_rand(30, 1200));

            $member = (new Member())
                ->setCardNumber(sprintf('ADH-%05d', $i))
                ->setFirstName($firstName)
                ->setLastName($lastName)
                ->setEmail(sprintf('%s.%s%d@example.test', $this->slug($firstName), $this->slug($lastName), $i))
                ->setPhone(sprintf('06 %02d %02d %02d %02d', mt_rand(10, 99), mt_rand(10, 99), mt_rand(10, 99), mt_rand(10, 99)))
                ->setBirthDate($this->randomDate(mt_rand(6000, 25000)))
                ->setHomeSite($sites[$i % \count($sites)])
                ->setSubscriptionPlan($plan)
                ->setSubscriptionStartDate($start)
                ->setSubscriptionEndDate($start->modify('+1 year'));

            if (0 === $i % 37) {
                $member->setStatus(MemberStatus::EXPIRED);
                $member->setSubscriptionEndDate($this->randomDate(mt_rand(30, 400)));
            }

            $manager->persist($member);
            $members[] = $member;

            if (0 === $i % 50) {
                $manager->flush();
            }
        }

        $manager->flush();

        return $members;
    }

    /** @param list<Member> $members @param list<Site> $sites @return list<Loan> */
    private function createActiveLoans(ObjectManager $manager, array $members, array $sites): array
    {
        $copies = $this->availableCopies($manager);
        $loans = [];
        $usedMembers = [];

        foreach ($copies as $copy) {
            if (\count($loans) >= self::ACTIVE_LOANS) {
                break;
            }

            $member = $members[mt_rand(0, \count($members) - 1)];
            if (isset($usedMembers[$member->getId()])) {
                continue;
            }
            $usedMembers[$member->getId()] = true;

            $plan = $member->getSubscriptionPlan();
            \assert(null !== $plan);

            $daysAgo = mt_rand(1, $plan->getLoanDurationDays() + 12);
            $loanedAt = $this->randomDate($daysAgo);
            $dueAt = $loanedAt->modify(sprintf('+%d days', $plan->getLoanDurationDays()));

            $loan = (new Loan())
                ->setCopy($copy)
                ->setMember($member)
                ->setSite($copy->getSite())
                ->setLoanedAt($loanedAt)
                ->setDueAt($dueAt)
                ->setStatus(LoanStatus::ACTIVE);

            if (0 === mt_rand(0, 9)) {
                $loan
                    ->setRenewCount(1)
                    ->setLastRenewedAt($loanedAt->modify(sprintf('+%d days', intdiv($plan->getLoanDurationDays(), 2))))
                    ->setDueAt($dueAt->modify(sprintf('+%d days', $plan->getRenewalDurationDays())));
            }

            $copy->setStatus(CopyStatus::LOANED);
            $manager->persist($loan);
            $loans[] = $loan;
        }

        $manager->flush();

        return $loans;
    }

    /** @param list<Member> $members @param list<Site> $sites @return list<Loan> */
    private function createReturnedLoans(ObjectManager $manager, array $members, array $sites): array
    {
        $copies = $this->availableCopies($manager);
        $loans = [];

        for ($i = 0; $i < self::RETURNED_LOANS; ++$i) {
            $copy = $copies[mt_rand(0, \count($copies) - 1)];
            $member = $members[mt_rand(0, \count($members) - 1)];
            $plan = $member->getSubscriptionPlan();
            \assert(null !== $plan);

            $loanedAt = $this->randomDate(mt_rand(20, 900));
            $returnedAt = $loanedAt->modify(sprintf('+%d days', mt_rand(3, $plan->getLoanDurationDays() + 5)));
            if ($returnedAt > new \DateTimeImmutable()) {
                $returnedAt = new \DateTimeImmutable('-1 day');
            }

            $loan = (new Loan())
                ->setCopy($copy)
                ->setMember($member)
                ->setSite($copy->getSite())
                ->setLoanedAt($loanedAt)
                ->setDueAt($loanedAt->modify(sprintf('+%d days', $plan->getLoanDurationDays())))
                ->setReturnedAt($returnedAt)
                ->setStatus(LoanStatus::RETURNED);

            $manager->persist($loan);
            $loans[] = $loan;

            if (0 === $i % 60) {
                $manager->flush();
            }
        }

        $manager->flush();

        return $loans;
    }

    /** @param list<Member> $members @param list<Site> $sites @param list<Loan> $returnedLoans */
    private function createReservations(ObjectManager $manager, array $members, array $sites, array $returnedLoans): void
    {
        $copies = $manager->getRepository(Copy::class)->findAll();

        // 10 réservations honorées, rattachées à un prêt passé.
        $fulfilled = 0;
        foreach ($returnedLoans as $loan) {
            if ($fulfilled >= 10) {
                break;
            }

            $work = $loan->getCopy()?->getEdition()?->getWork();
            if (null === $work) {
                continue;
            }

            $reservation = (new Reservation())
                ->setMember($loan->getMember())
                ->setWork($work)
                ->setPickupSite($loan->getSite())
                ->setCopy($loan->getCopy())
                ->setStatus(ReservationStatus::FULFILLED)
                ->setRequestedAt($loan->getLoanedAt()->modify('-5 days'))
                ->setReadyAt($loan->getLoanedAt()->modify('-2 days'))
                ->setHoldsUntil($loan->getLoanedAt()->modify('+1 day'))
                ->setFulfilledAt($loan->getLoanedAt());

            $loan->setReservation($reservation);
            $manager->persist($reservation);
            ++$fulfilled;
        }

        // 20 en attente, 8 prêtes, 4 expirées, 3 annulées.
        $statuses = array_merge(
            array_fill(0, 20, ReservationStatus::PENDING),
            array_fill(0, 8, ReservationStatus::READY),
            array_fill(0, 4, ReservationStatus::EXPIRED),
            array_fill(0, 3, ReservationStatus::CANCELLED),
        );

        foreach ($statuses as $status) {
            $member = $members[mt_rand(0, \count($members) - 1)];
            $copy = $copies[mt_rand(0, \count($copies) - 1)];
            $work = $copy->getEdition()?->getWork();
            if (null === $work) {
                continue;
            }

            $reservation = (new Reservation())
                ->setMember($member)
                ->setWork($work)
                ->setPickupSite($sites[mt_rand(0, \count($sites) - 1)])
                ->setPreferredEdition($copy->getEdition())
                ->setStatus($status)
                ->setRequestedAt($this->randomDate(mt_rand(1, 60)));

            if (ReservationStatus::READY === $status) {
                $heldCopy = $this->availableCopyAt($manager, $reservation->getPickupSite(), $work);
                if (null !== $heldCopy) {
                    $heldCopy->setStatus(CopyStatus::ON_HOLD);
                    $reservation
                        ->setCopy($heldCopy)
                        ->setReadyAt($this->randomDate(mt_rand(1, 2)))
                        ->setHoldsUntil($this->randomDate(1)->modify('+3 days'))
                        ->setNotifiedAt($this->randomDate(1));
                } else {
                    $reservation->setStatus(ReservationStatus::PENDING);
                }
            }

            if (ReservationStatus::EXPIRED === $status) {
                $readyAt = $this->randomDate(mt_rand(6, 20));
                $reservation
                    ->setReadyAt($readyAt)
                    ->setHoldsUntil($readyAt->modify('+3 days'));
            }

            if (ReservationStatus::CANCELLED === $status) {
                $reservation
                    ->setCancelledAt($this->randomDate(mt_rand(1, 30)))
                    ->setCancelReason(CancelReason::MEMBER);
            }

            $manager->persist($reservation);
        }

        $manager->flush();
    }

    /** @param list<Site> $sites */
    private function createTransfers(ObjectManager $manager, array $sites): void
    {
        $copies = $manager->getRepository(Copy::class)->findBy(['status' => CopyStatus::AVAILABLE]);
        shuffle($copies);

        $plan = [
            [TransferStatus::IN_TRANSIT, 6, TransferReason::REBALANCING],
            [TransferStatus::REQUESTED, 2, TransferReason::RESERVATION_HOLD],
            [TransferStatus::RECEIVED, 6, TransferReason::RETURN_TO_OWNER],
            [TransferStatus::CANCELLED, 2, TransferReason::MEMBER_REQUEST],
        ];

        $index = 0;
        foreach ($plan as [$status, $count, $reason]) {
            for ($i = 0; $i < $count && isset($copies[$index]); ++$i, ++$index) {
                $copy = $copies[$index];
                $fromSite = $copy->getSite();
                $toSite = $fromSite === $sites[0] ? $sites[1] : $sites[0];

                $transfer = (new Transfer())
                    ->setCopy($copy)
                    ->setFromSite($fromSite)
                    ->setToSite($toSite)
                    ->setReason($reason)
                    ->setStatus($status)
                    ->setRequestedAt($this->randomDate(mt_rand(2, 30)));

                switch ($status) {
                    case TransferStatus::IN_TRANSIT:
                        $copy->setStatus(CopyStatus::IN_TRANSIT);
                        break;
                    case TransferStatus::REQUESTED:
                        $copy->setStatus(CopyStatus::ALLOCATED);
                        break;
                    case TransferStatus::RECEIVED:
                        $transfer->setReceivedAt($this->randomDate(mt_rand(1, 20)));
                        $copy->setSite($toSite);
                        break;
                    case TransferStatus::CANCELLED:
                        $transfer->setCancelledAt($this->randomDate(mt_rand(1, 15)));
                        break;
                }

                $manager->persist($transfer);
            }
        }

        $manager->flush();
    }

    /** @param list<Member> $members @param list<Loan> $activeLoans @return list<Penalty> */
    private function createPenalties(ObjectManager $manager, array $members, array $activeLoans): array
    {
        $penalties = [];
        $now = new \DateTimeImmutable();

        foreach ($activeLoans as $loan) {
            if (!$loan->isOverdueAt($now) || 0 !== mt_rand(0, 1)) {
                continue;
            }

            $lateDays = max(1, $loan->getLateDaysAt($now));
            $suspension = max(2, (int) ceil($lateDays / 7) * 3);
            $startsAt = $loan->getDueAt()->modify('+1 day');

            $penalty = (new Penalty())
                ->setMember($loan->getMember())
                ->setLoan($loan)
                ->setType(PenaltyType::LATE_RETURN)
                ->setSuspensionDays($suspension)
                ->setAmount(number_format($lateDays * 0.15, 2, '.', ''))
                ->setStartsAt($startsAt)
                ->setEndsAt($startsAt->modify(sprintf('+%d days', $suspension)))
                ->setStatus(PenaltyStatus::ACTIVE)
                ->setReason(sprintf('Retour en retard de %d jour(s).', $lateDays));

            $manager->persist($penalty);
            $penalties[] = $penalty;
        }

        // Quelques pénalités soldées, pour l'historique.
        for ($i = 0; $i < 12; ++$i) {
            $member = $members[mt_rand(0, \count($members) - 1)];
            $startsAt = $this->randomDate(mt_rand(120, 900));

            $penalty = (new Penalty())
                ->setMember($member)
                ->setType(PenaltyType::LATE_RETURN)
                ->setSuspensionDays(mt_rand(2, 10))
                ->setAmount(number_format(mt_rand(50, 400) / 100, 2, '.', ''))
                ->setStartsAt($startsAt)
                ->setEndsAt($startsAt->modify('+7 days'))
                ->setStatus(PenaltyStatus::SERVED)
                ->setReason('Pénalité soldée (historique).');

            $manager->persist($penalty);
            $penalties[] = $penalty;
        }

        for ($i = 0; $i < 3; ++$i) {
            $member = $members[mt_rand(0, \count($members) - 1)];
            $startsAt = $this->randomDate(mt_rand(30, 300));

            $penalty = (new Penalty())
                ->setMember($member)
                ->setType(PenaltyType::DAMAGED_COPY)
                ->setSuspensionDays(0)
                ->setAmount('5.00')
                ->setStartsAt($startsAt)
                ->setStatus(PenaltyStatus::WAIVED)
                ->setReason('Document abîmé — geste commercial.');

            $manager->persist($penalty);
            $penalties[] = $penalty;
        }

        $manager->flush();

        return $penalties;
    }

    /** @param list<Member> $members */
    private function createUsers(ObjectManager $manager, array $members): void
    {
        $accounts = [
            ['admin@mediatheque.test', 'Administrateur réseau', [User::ROLE_ADMIN, User::ROLE_BIBLIOTHECAIRE], null],
            ['bibliothecaire@mediatheque.test', 'Bibliothécaire du Centre', [User::ROLE_BIBLIOTHECAIRE], null],
            // Compte adhérent stable pour la démonstration (le membre garde son e-mail de contact).
            ['adherent@mediatheque.test', 'Adhérent de démonstration', [User::ROLE_ADHERENT], $members[0]],
        ];

        foreach ($accounts as [$email, $displayName, $roles, $member]) {
            $user = (new User())
                ->setEmail($email)
                ->setDisplayName($displayName)
                ->setRoles($roles)
                ->setMember($member);
            $user->setPassword($this->passwordHasher->hashPassword($user, 'password'));
            $manager->persist($user);
        }

        for ($i = 0; $i < 5; ++$i) {
            // Décalé de 1 : $members[0] est déjà rattaché au compte de démonstration.
            $member = $members[$i * 7 + 1];
            $user = (new User())
                ->setEmail($member->getEmail())
                ->setDisplayName($member->getFullName())
                ->setRoles([User::ROLE_ADHERENT])
                ->setMember($member);
            $user->setPassword($this->passwordHasher->hashPassword($user, 'password'));
            $manager->persist($user);
        }

        $manager->flush();
    }

    private function createImportLogs(ObjectManager $manager): void
    {
        $editions = $manager->getRepository(Edition::class)->findBy([], ['id' => 'ASC'], 12);

        $statuses = [
            ImportStatus::IMPORTED, ImportStatus::IMPORTED, ImportStatus::IMPORTED,
            ImportStatus::PARTIAL, ImportStatus::PARTIAL, ImportStatus::CONFLICT,
            ImportStatus::CONFLICT, ImportStatus::NOT_FOUND, ImportStatus::NOT_FOUND,
            ImportStatus::ERROR, ImportStatus::IMPORTED, ImportStatus::PARTIAL,
        ];

        foreach ($editions as $index => $edition) {
            $log = (new ImportLog())
                ->setIsbn13($edition->getIsbn13())
                ->setSource(0 === $index % 5 ? MetadataSource::MANUAL : MetadataSource::OPEN_LIBRARY)
                ->setStatus($statuses[$index] ?? ImportStatus::IMPORTED)
                ->setEdition($edition)
                ->setMessage(match ($statuses[$index] ?? ImportStatus::IMPORTED) {
                    ImportStatus::IMPORTED => 'Notice complète importée.',
                    ImportStatus::PARTIAL => 'Métadonnées incomplètes : relecture nécessaire.',
                    ImportStatus::CONFLICT => 'L’ISBN existe déjà dans le catalogue, aucune écriture.',
                    ImportStatus::NOT_FOUND => 'ISBN absent d’Open Library.',
                    default => 'Erreur réseau pendant l’appel.',
                });

            $manager->persist($log);
        }

        $manager->flush();
    }

    /** @return list<Copy> */
    private function availableCopies(ObjectManager $manager): array
    {
        /** @var list<Copy> $copies */
        $copies = $manager->getRepository(Copy::class)->findBy(['status' => CopyStatus::AVAILABLE]);

        return array_values(array_filter($copies, static fn (Copy $copy): bool => $copy->isLoanable()));
    }

    private function availableCopyAt(ObjectManager $manager, Site $site, Work $work): ?Copy
    {
        /** @var list<Copy> $copies */
        $copies = $manager->getRepository(Copy::class)->findBy(['site' => $site, 'status' => CopyStatus::AVAILABLE]);

        foreach ($copies as $copy) {
            if ($copy->isLoanable() && $copy->getEdition()?->getWork() === $work) {
                return $copy;
            }
        }

        return null;
    }

    private function randomDate(int $daysAgo): \DateTimeImmutable
    {
        return new \DateTimeImmutable(sprintf('-%d days', $daysAgo))->setTime(mt_rand(8, 19), mt_rand(0, 59));
    }

    private function slug(string $value): string
    {
        $value = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $value) ?: $value;

        return preg_replace('/[^a-z0-9]+/', '.', strtolower($value)) ?? 'adherent';
    }
}
