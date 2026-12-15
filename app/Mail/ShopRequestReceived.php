<?php

namespace App\Mail;

use App\Models\ShopProduct;
use App\Models\ShopRequest;
use Illuminate\Mail\Mailable;

/**
 * Misafire (kendi dilinde): "Talebin satıcıya iletildi" + talep numarası + "satıcı biz değiliz".
 * Konudaki "[MG-12345]" sayesinde misafir bu e-postayı yanıtlarsa cevabı panelin aracı mail sistemi satıcıya iletir
 * (misafirin adresi satıcıya görünmez).
 */
class ShopRequestReceived extends Mailable
{
    public function __construct(public ShopRequest $item, public ?ShopProduct $product) {}

    public function build()
    {
        $name = $this->product?->getTranslation('name', app()->getLocale()) ?: $this->item->product_name;

        return $this->subject('[' . $this->item->reference . '] ' . __('shop-page.mail_subject', ['product' => $name]))
            ->replyTo(config('mail.contact_to') ?: config('mail.from.address'), 'TripSpoiler')
            ->view('emails.shop-request-received', ['productName' => $name]);
    }
}
