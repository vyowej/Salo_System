<?php

namespace App\Features\Auth\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $otpCode;

    public string $resetUrl;

    public function __construct(
        public User $user,
        string $plainToken,
        public int $expiryMinutes = 10,
    ) {
        $this->otpCode = $plainToken;
        $frontendUrl = rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/');

        $this->resetUrl = $frontendUrl.'/reset-password?'.http_build_query([
            'token' => $plainToken,
            'email' => $user->email,
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'SALO — Your Password Reset Code',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.otp-html',
            text: 'emails.auth.password-reset',
            with: [
                'emailTitle' => 'Reset Your Password',
                'recipientName' => trim((string) ($this->user->first_name ?? '')),
                'introText' => "We received a request to reset the password for your SALO account ({$this->user->email}). Enter the 6-digit code below to continue:",
                'otpCode' => $this->otpCode,
                'expiryMinutes' => $this->expiryMinutes,
            ],
        );
    }
}
