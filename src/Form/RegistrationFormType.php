<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Rejestracja: e-mail, nazwa i hasło min. 8 znaków (WF-23).
 */
final class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'auth.field.email',
                'attr' => ['autocomplete' => 'email', 'placeholder' => 'auth.placeholder.email'],
                'constraints' => [
                    new Assert\NotBlank(message: 'auth.error.email_blank'),
                    new Assert\Email(message: 'auth.error.email_invalid'),
                    new Assert\Length(max: 180),
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'auth.field.name',
                'attr' => ['autocomplete' => 'nickname', 'placeholder' => 'auth.placeholder.name'],
                'constraints' => [
                    new Assert\NotBlank(message: 'auth.error.name_blank'),
                    new Assert\Length(min: 2, max: 80, minMessage: 'auth.error.name_short', maxMessage: 'auth.error.name_long'),
                ],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'auth.error.password_mismatch',
                'first_options' => [
                    'label' => 'auth.field.password',
                    'attr' => ['autocomplete' => 'new-password'],
                    'help' => 'auth.help.password',
                ],
                'second_options' => [
                    'label' => 'auth.field.password_repeat',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'auth.error.password_blank'),
                    new Assert\Length(min: 8, max: 4096, minMessage: 'auth.error.password_short'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'translation_domain' => 'messages',
        ]);
    }
}
