<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Saisie d'un ou plusieurs ISBN à importer depuis Open Library.
 */
final class ImportRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('isbns', TextareaType::class, [
            'label' => 'ISBN à importer',
            'mapped' => false,
            'required' => true,
            'attr' => [
                'rows' => 6,
                'placeholder' => "9780140328721\n9782070413119",
            ],
            'help' => 'Un ISBN par ligne (10 ou 13 chiffres, tirets acceptés). Les doublons sont signalés, jamais écrasés.',
            'constraints' => [
                new Assert\NotBlank(message: 'Saisissez au moins un ISBN.'),
                new Assert\Regex(
                    pattern: '/^[\s\dXx,;-]+$/',
                    message: 'Uniquement des ISBN, séparés par des espaces, virgules ou retours à la ligne.'
                ),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['mapped' => false]);
    }
}
