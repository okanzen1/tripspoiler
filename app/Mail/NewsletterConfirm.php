<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/** Bülten: "aboneliğini onayla" (imzalı link, 7 gün geçerli). Onaylanmadan abone kaydı olmaz. */
class NewsletterConfirm extends Mailable
{
    public function __construct(public string $url) {}

    public function build()
    {
        return $this->subject(__('newsletter-subscribe.confirm_subject'))
            ->view('emails.newsletter-confirm');
    }
}
