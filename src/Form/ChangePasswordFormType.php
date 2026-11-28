<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Zmiana hasła (WF-27): obecne hasło + nowe (min. 8 znaków) powtórzone dwa razy.
 */
final class ChangePasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'account.field.current_password',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new Assert\NotBlank(message: 'auth.error.password_blank'),
                    new UserPassword(message: 'account.error.current_password'),
                ],
            ])
            ->add('newPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'auth.error.password_mismatch',
                'first_options' => [
                    'label' => 'account.field.new_password',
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
        $resolver->setDefaults(['translation_domain' => 'messages']);
    }
}
