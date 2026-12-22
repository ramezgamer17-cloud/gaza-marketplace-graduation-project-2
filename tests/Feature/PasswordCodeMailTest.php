<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Tests\TestCase;

class PasswordCodeMailTest extends TestCase
{
    public function test_email_template_renders_the_code_and_safety_instructions(): void
    {
        $mail = (new PasswordResetCode('482619'))->toMail(new User);
        $this->assertSame('رمز استعادة كلمة المرور — سوق غزة', $mail->subject);
        $this->assertStringContainsString('482619', $mail->render());
        $this->assertStringContainsString('10 دقائق', $mail->render());
        $this->assertStringContainsString('482619', view('emails.password-reset-code-text', ['code' => '482619'])->render());
    }
}
