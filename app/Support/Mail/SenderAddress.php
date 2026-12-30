<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Models\Setting;
use Illuminate\Mail\Mailables\Address;

/**
 * The address notification mails are sent from: the mail_from setting.
 */
final class SenderAddress
{
    /**
     * Null while the setting is empty, the mail then going out from the
     * mailer's own default address.
     */
    public static function configured(): ?Address
    {
        $fromAddress = Setting::get('mail_from');

        return filled($fromAddress) ? new Address($fromAddress) : null;
    }
}
