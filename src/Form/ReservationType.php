<?php

namespace App\Form;

use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Site;
use App\Entity\Work;
use App\Repository\MemberRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Réservation réseau : l'œuvre visée, le site de retrait et, en option,
 * l'édition préférée (le catalogue gagne toujours).
 */
final class ReservationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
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
            ])
            ->add('work', EntityType::class, [
                'class' => Work::class,
                'label' => 'Œuvre',
                'choice_label' => 'title',
                'query_builder' => static fn (\App\Repository\WorkRepository $repository) => $repository->createQueryBuilder('w')
                    ->orderBy('w.title', 'ASC'),
                'placeholder' => 'Choisir une œuvre',
            ])
            ->add('pickupSite', EntityType::class, [
                'class' => Site::class,
                'label' => 'Site de retrait',
                'choice_label' => 'name',
                'help' => 'L’adhérent peut retirer dans l’un ou l’autre site du réseau.',
            ])
            ->add('preferredEdition', EntityType::class, [
                'class' => Edition::class,
                'label' => 'Édition souhaitée',
                'choice_label' => static fn (Edition $edition): string => sprintf(
                    '%s — %s (%s)',
                    (string) $edition->getWork()?->getTitle(),
                    (string) ($edition->getPublisher() ?? 'éditeur inconnu'),
                    (string) ($edition->getPublicationYear() ?? 'année inconnue')
                ),
                'required' => false,
                'placeholder' => 'Peu importe',
                'help' => 'Indicatif : seule l’œuvre est réservée.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['mapped' => false]);
    }
}
