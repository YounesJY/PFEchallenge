<?php

namespace App\Form;

use App\Entity\Edition;
use App\Entity\Work;
use App\Enum\MetadataSource;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EditionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('work', EntityType::class, [
                'class' => Work::class,
                'label' => 'Œuvre',
                'choice_label' => static fn (Work $work): string => (string) $work->getTitle(),
                'placeholder' => 'Choisir une œuvre',
            ])
            ->add('isbn13', TextType::class, [
                'label' => 'ISBN-13',
                'required' => false,
                'help' => '13 chiffres, unique : c’est la clé d’import Open Library.',
            ])
            ->add('isbn10', TextType::class, [
                'label' => 'ISBN-10',
                'required' => false,
            ])
            ->add('publisher', TextType::class, [
                'label' => 'Éditeur',
                'required' => false,
            ])
            ->add('publicationYear', IntegerType::class, [
                'label' => 'Année de publication',
                'required' => false,
            ])
            ->add('language', TextType::class, [
                'label' => 'Langue',
                'required' => false,
                'help' => 'Code ISO 639 : fre, eng, jpn…',
            ])
            ->add('pageCount', IntegerType::class, [
                'label' => 'Nombre de pages',
                'required' => false,
            ])
            ->add('binding', TextType::class, [
                'label' => 'Reliure',
                'required' => false,
                'help' => 'Broché, relié, poche, album cartonné…',
            ])
            ->add('coverUrl', UrlType::class, [
                'label' => 'Couverture (URL)',
                'required' => false,
                'default_protocol' => 'https',
            ])
            ->add('metadataSource', EnumType::class, [
                'class' => MetadataSource::class,
                'label' => 'Provenance des métadonnées',
                'choice_label' => static fn (MetadataSource $source): string => $source->label(),
                'placeholder' => 'Non renseignée',
                'required' => false,
            ])
            ->add('needsReview', CheckboxType::class, [
                'label' => 'Notice à relire',
                'required' => false,
                'help' => 'Cochée quand l’import Open Library est incomplet ou ambigu.',
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes internes',
                'required' => false,
                'attr' => ['rows' => 3],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Edition::class,
        ]);
    }
}
