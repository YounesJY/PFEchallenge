<?php

namespace App\Tests\Support;

use App\Entity\Member;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Crée un adhérent jetable et son compte pour les tests fonctionnels.
 *
 * Les fixtures ne sont jamais modifiées : seul le jeu créé ici est supprimé
 * en fin de test, y compris les prêts, réservations et pénalités qui le
 * référencent (les clés étrangères sont en RESTRICT).
 */
trait TestMember
{
    private function createTestMember(
        EntityManagerInterface $entityManager,
        SubscriptionPlan $plan,
        Site $site,
        string $suffix,
    ): User {
        $member = (new Member())
            ->setCardNumber('TEST-'.$suffix)
            ->setFirstName('Camille')
            ->setLastName('Test '.$suffix)
            ->setEmail('test.'.$suffix.'@mediatheque.test')
            ->setHomeSite($site)
            ->setSubscriptionPlan($plan)
            ->setSubscriptionStartDate(new \DateTimeImmutable('-1 month'))
            ->setSubscriptionEndDate(new \DateTimeImmutable('+11 months'));

        $user = (new User())
            ->setEmail('test.'.$suffix.'@mediatheque.test')
            ->setDisplayName('Camille Test')
            ->setRoles([User::ROLE_ADHERENT])
            ->setMember($member);

        // Le mot de passe n'est pas utilisé (loginUser), mais l'entité exige
        // une valeur : on garde un vrai hachage pour rester réaliste.
        $user->setPassword(password_hash('password', \PASSWORD_BCRYPT, ['cost' => 4]));

        $entityManager->persist($member);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    private function removeTestUser(User $user): void
    {
        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $connection = $entityManager->getConnection();
        $memberId = $user->getMember()?->getId();

        if (null !== $memberId) {
            $connection->executeStatement('DELETE FROM penalty WHERE member_id = ?', [$memberId]);
            $connection->executeStatement('DELETE FROM loan WHERE member_id = ?', [$memberId]);
            $connection->executeStatement('DELETE FROM reservation WHERE member_id = ?', [$memberId]);
        }

        $connection->executeStatement('DELETE FROM app_user WHERE id = ?', [$user->getId()]);

        if (null !== $memberId) {
            $connection->executeStatement('DELETE FROM member WHERE id = ?', [$memberId]);
        }

        $entityManager->clear();
    }

    /**
     * Jeton CSRF lu dans le formulaire rendu, comme le ferait un navigateur.
     */
    private function formToken(Crawler $crawler, string $formSelector): string
    {
        $field = $crawler->filter($formSelector.' input[name="_token"]');

        self::assertGreaterThan(0, $field->count(), 'Jeton CSRF introuvable pour '.$formSelector);

        return (string) $field->first()->attr('value');
    }
}
