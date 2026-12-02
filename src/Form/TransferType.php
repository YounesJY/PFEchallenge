<?php

namespace App\Form;

use App\Entity\Copy;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\TransferReason;
use App\Repository\CopyRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Demande de transfert inter-sites d'un exemplaire disponible.
 */
final class TransferType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('copy', EntityType::class, [
                'class' => Copy::class,
                'label' => 'Exemplaire',
                'choice_label' => static fn (Copy $copy): string => sprintf(
                    '%s — %s (%s)',
                    (string) $copy->getInventoryCode(),
                    (string) $copy->getEdition()?->getWork()?->getTitle(),
                    (string) $copy->getSite()?->getName()
                ),
                'query_builder' => static fn (CopyRepository $repository) => $repository->createQueryBuilder('c')
                    ->andWhere('c.status = :status')
                    ->setParameter('status', CopyStatus::AVAILABLE->value)
                    ->orderBy('c.inventoryCode', 'ASC'),
                'placeholder' => 'Choisir un exemplaire',
            ])
            ->add('toSite', EntityType::class, [
                'class' => Site::class,
                'label' => 'Site de destination',
                'choice_label' => 'name',
            ])
            ->add('reason', EnumType::class, [
                'class' => TransferReason::class,
                'label' => 'Motif',
                'choice_label' => static fn (TransferReason $reason): string => $reason->label(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['mapped' => false]);
    }
}
