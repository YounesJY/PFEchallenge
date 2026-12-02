<?php

namespace App\Form;

use App\Entity\Copy;
use App\Entity\Member;
use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use App\Repository\MemberRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Prêt au comptoir : un exemplaire disponible et un adhérent.
 * Le site du prêt est celui de l'exemplaire.
 */
final class LoanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('copy', EntityType::class, [
                'class' => Copy::class,
                'label' => 'Exemplaire',
                'choice_label' => static fn (Copy $copy): string => sprintf(
                    '%s — %s',
                    (string) $copy->getInventoryCode(),
                    (string) $copy->getEdition()?->getWork()?->getTitle()
                ),
                'query_builder' => static fn (CopyRepository $repository) => $repository->createQueryBuilder('c')
                    ->andWhere('c.status = :status')
                    ->andWhere('c.isLoanable = true')
                    ->setParameter('status', CopyStatus::AVAILABLE->value)
                    ->orderBy('c.inventoryCode', 'ASC'),
                'placeholder' => 'Choisir un exemplaire disponible',
            ])
            ->add('member', EntityType::class, [
                'class' => Member::class,
                'label' => 'Adhérent',
                'choice_label' => static fn (Member $member): string => sprintf(
                    '%s — %s',
                    (string) $member->getCardNumber(),
                    $member->getFullName()
                ),
                'query_builder' => static fn (MemberRepository $repository) => $repository->createQueryBuilder('m')
                    ->orderBy('m.lastName', 'ASC')
                    ->addOrderBy('m.firstName', 'ASC'),
                'placeholder' => 'Choisir un adhérent',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['mapped' => false]);
    }
}
