<?php

namespace App\Form;

use App\Entity\Category;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Nom de la catégorie'])
            ->add('slug', TextType::class, [
                'label' => 'Identifiant (slug)',
                'help' => 'Minuscules, chiffres et tirets : roman, science-fiction…',
            ])
            ->add('parent', EntityType::class, [
                'class' => Category::class,
                'label' => 'Catégorie parente',
                'choice_label' => 'name',
                'placeholder' => 'Aucune (catégorie racine)',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Category::class,
        ]);
    }
}
