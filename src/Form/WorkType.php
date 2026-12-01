<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\Work;
use App\Enum\MediaType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'Titre'])
            ->add('subtitle', TextType::class, [
                'label' => 'Sous-titre',
                'required' => false,
            ])
            ->add('sortTitle', TextType::class, [
                'label' => 'Titre de tri',
                'required' => false,
                'help' => 'Laisser vide pour utiliser le titre.',
            ])
            ->add('originalTitle', TextType::class, [
                'label' => 'Titre original',
                'required' => false,
            ])
            ->add('originalLanguage', TextType::class, [
                'label' => 'Langue d’origine',
                'required' => false,
                'help' => 'Code ISO 639 : fre, eng, jpn…',
            ])
            ->add('mediaType', EnumType::class, [
                'class' => MediaType::class,
                'label' => 'Type de document',
                'choice_label' => static fn (MediaType $type): string => $type->label(),
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'label' => 'Catégorie',
                'choice_label' => 'name',
                'placeholder' => 'Non classée',
                'required' => false,
            ])
            ->add('firstPublicationYear', IntegerType::class, [
                'label' => 'Année de première publication',
                'required' => false,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Résumé',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('coverUrl', UrlType::class, [
                'label' => 'Couverture (URL)',
                'required' => false,
                'default_protocol' => 'https',
            ])
            ->add('slug', TextType::class, [
                'label' => 'Identifiant (slug)',
                'required' => false,
                'help' => 'Généré automatiquement depuis le titre si laissé vide.',
            ])
            ->add('openLibraryWorkKey', TextType::class, [
                'label' => 'Clé Open Library',
                'required' => false,
                'help' => 'Renseignée par l’import, jamais écrasée (niveau 4).',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Work::class,
        ]);
    }
}
