<?php

namespace App\Form;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CopyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('edition', EntityType::class, [
                'class' => Edition::class,
                'label' => 'Édition',
                'choice_label' => static fn (Edition $edition): string => (string) $edition,
                'placeholder' => 'Choisir une édition',
            ])
            ->add('inventoryCode', TextType::class, [
                'label' => 'Cote',
                'help' => 'Identifiant physique unique de l’exemplaire.',
            ])
            ->add('site', EntityType::class, [
                'class' => Site::class,
                'label' => 'Site de rattachement actuel',
                'choice_label' => 'name',
            ])
            ->add('owningSite', EntityType::class, [
                'class' => Site::class,
                'label' => 'Site propriétaire',
                'choice_label' => 'name',
                'help' => 'Là où l’exemplaire doit revenir après circulation.',
            ])
            ->add('status', EnumType::class, [
                'class' => CopyStatus::class,
                'label' => 'Statut',
                'choice_label' => static fn (CopyStatus $status): string => $status->label(),
            ])
            ->add('condition', EnumType::class, [
                'class' => CopyCondition::class,
                'label' => 'État',
                'choice_label' => static fn (CopyCondition $condition): string => $condition->label(),
            ])
            ->add('isLoanable', CheckboxType::class, [
                'label' => 'Prêtable',
                'required' => false,
                'help' => 'À décocher pour un exemplaire réservé au consultation sur place.',
            ])
            ->add('locationCode', TextType::class, [
                'label' => 'Emplacement',
                'required' => false,
                'help' => 'Rayon ou magasin : A-12, B-04…',
            ])
            ->add('acquiredAt', DateType::class, [
                'label' => 'Date d’acquisition',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('acquisitionPrice', TextType::class, [
                'label' => 'Prix d’achat (€)',
                'required' => false,
            ])
            ->add('withdrawnAt', DateType::class, [
                'label' => 'Date de réforme',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'attr' => ['rows' => 2],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Copy::class,
        ]);
    }
}
