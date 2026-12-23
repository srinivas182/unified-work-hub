<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** A company's legal details and VAT position, as it puts them on its paper (Sprint 23A). */
final readonly class BusinessDetails
{
    public function __construct(
        public string $name,
        public ?string $registrationNumber,
        public bool $vatRegistered,
        public ?string $vatNumber,
        public ?string $address,
        public ?string $email,
        public ?string $phone,
    ) {}

    /** @return array{name: string, address: string|null, vat_number: string|null, registration_number: string|null, email: string|null, phone: string|null} */
    public function forPaper(): array
    {
        return ['name' => $this->name, 'address' => $this->address, 'vat_number' => $this->vatRegistered ? $this->vatNumber : null,
            'registration_number' => $this->registrationNumber, 'email' => $this->email, 'phone' => $this->phone];
    }
}
