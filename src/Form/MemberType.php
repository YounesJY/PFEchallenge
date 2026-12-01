<?php

namespace App\Form;

use App\Entity\Member;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Enum\MemberStatus;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MemberType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('cardNumber', TextType::class, [
                'label' => 'Numéro de carte',
                'help' => 'Identifiant unique, par exemple ADH-00042.',
            ])
            ->add('firstName', TextType::class, ['label' => 'Prénom'])
            ->add('lastName', TextType::class, ['label' => 'Nom'])
            ->add('email', EmailType::class, ['label' => 'Courriel'])
            ->add('phone', TextType::class, [
                'label' => 'Téléphone',
                'required' => false,
            ])
            ->add('birthDate', DateType::class, [
                'label' => 'Date de naissance',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('homeSite', EntityType::class, [
                'class' => Site::class,
                'label' => 'Site de rattachement',
                'choice_label' => 'name',
                'placeholder' => 'Aucun',
                'required' => false,
                'help' => 'Indicatif : l’adhérent circule librement dans le réseau.',
            ])
            ->add('subscriptionPlan', EntityType::class, [
                'class' => SubscriptionPlan::class,
                'label' => 'Formule d’abonnement',
                'choice_label' => 'name',
                'placeholder' => 'Choisir une formule',
            ])
            ->add('subscriptionStartDate', DateType::class, [
                'label' => 'Début d’abonnement',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('subscriptionEndDate', DateType::class, [
                'label' => 'Fin d’abonnement',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('status', EnumType::class, [
                'class' => MemberStatus::class,
                'label' => 'Statut',
                'choice_label' => static fn (MemberStatus $status): string => $status->label(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Member::class,
        ]);
    }
}
