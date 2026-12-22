<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

describe('ResetPassword', function (): void {
    describe('toMail', function (): void {
        it('should be written in Spanish, with a text linked under the button', function (): void {
            Notification::fake();
            $user = User::factory()->create(['email' => 'equipo@example.test']);

            $this->post('/forgot-password', ['email' => 'equipo@example.test'])->assertSessionHasNoErrors();

            Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
                $mail = $notification->toMail($user);
                $html = (string) $mail->render();

                expect($mail->subject)->toBe('Cambia tu contraseña')
                    ->and($mail->actionText)->toBe('Elegir nueva contraseña')
                    ->and($html)->toContain('Hola:', 'El enlace caduca en 60 minutos', 'Un saludo,', 'abre este enlace', 'Todos los derechos reservados.')
                    ->not->toContain('Hello')
                    ->not->toContain('password reset')
                    ->not->toContain('Regards')
                    ->not->toContain('having trouble')
                    ->not->toContain('All rights reserved')
                    ->not->toContain('>'.e($mail->actionUrl))
                    ->not->toMatch('/<a [^>]*break-all/');

                return true;
            });
        });
    });
});
