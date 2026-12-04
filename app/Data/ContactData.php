<?php

namespace App\Data;

use App\Enums\Language;
use App\Models\Contact;
use App\Support\Phone;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class ContactData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $jobTitle,
        public bool $isPrimary,
        public bool $isBilling,
        public bool $isTechnical,
        public bool $isDecisionMaker,
        public ?string $phone,
        public ?string $phoneDisplay,
        public bool $phoneIsWhatsapp,
        /** Only for a mobile marked as on WhatsApp: a landline never gets a link. */
        public ?string $whatsappUrl,
        public ?string $email,
        public ?Language $preferredLanguage,
        public ?string $notes,
        public ?string $leftOn,
    ) {}

    public static function fromContact(Contact $contact): self
    {
        return new self(
            id: $contact->id,
            name: $contact->name,
            jobTitle: $contact->job_title,
            isPrimary: $contact->is_primary,
            isBilling: $contact->is_billing,
            isTechnical: $contact->is_technical,
            isDecisionMaker: $contact->is_decision_maker,
            phone: $contact->phone,
            phoneDisplay: Phone::formatLocal($contact->phone) ?? $contact->phone,
            phoneIsWhatsapp: $contact->phone_is_whatsapp,
            whatsappUrl: $contact->phone_is_whatsapp ? Phone::whatsappUrl($contact->phone) : null,
            email: $contact->email,
            preferredLanguage: $contact->preferred_language,
            notes: $contact->notes,
            leftOn: $contact->left_on?->toDateString(),
        );
    }
}
