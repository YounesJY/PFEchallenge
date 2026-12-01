<?php

namespace App\Form;

use App\Entity\SubscriptionPlan;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SubscriptionPlanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code', TextType::class, [
                'label' => 'Code',
                'help' => 'JEUNE, ADULTE, ETUDIANT, PREMIUM…',
            ])
            ->add('name', TextType::class, ['label' => 'Libellé'])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('maxConcurrentLoans', IntegerType::class, [
                'label' => 'Prêts simultanés',
                'help' => 'Nombre de prêts en cours autorisés.',
            ])
            ->add('loanDurationDays', IntegerType::class, ['label' => 'Durée du prêt (jours)'])
            ->add('maxRenewals', IntegerType::class, ['label' => 'Prolongations autorisées'])
            ->add('renewalDurationDays', IntegerType::class, ['label' => 'Durée d’une prolongation (jours)'])
            ->add('maxConcurrentReservations', IntegerType::class, ['label' => 'Réservations simultanées'])
            ->add('annualFee', TextType::class, [
                'label' => 'Cotisation annuelle (€)',
                'help' => 'Montant informatif : aucun encaissement dans l’application.',
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Formule proposée à la vente',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SubscriptionPlan::class,
        ]);
    }
}
