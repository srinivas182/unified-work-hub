<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * For notifications: adds the workspace's name and logo to the email layout
 * (resources/views/vendor/mail). Set `$brand` when creating the notification.
 */
trait BrandsMail
{
    public ?MailBrand $brand = null;

    public function withBrand(?MailBrand $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    protected function branded(MailMessage $message): MailMessage
    {
        $brand = $this->brand ?? MailBrand::platform();
        $message->viewData = [...$message->viewData, 'brand' => $brand->toView()];

        return $message->salutation('Thanks,'."\n".$brand->name);
    }
}
