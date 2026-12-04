<?php

use App\Support\Phone;

test('all supported Algerian mobile formats normalize to the same canonical form', function () {
    $input = [
        '0550 12 34 56',
        '+213 550 12 34 56',
        '00213550123456',
        '+213 (0)550 12 34 56',
        '213550123456',
        '0550123456',
    ];

    foreach ($input as $phone) {
        expect(Phone::normalize($phone))->toBe('213550123456');
    }
});

test('canonical phone helpers produce E.164, local and WhatsApp forms', function () {
    expect(Phone::toE164('0550 12 34 56'))->toBe('+213550123456')
        ->and(Phone::toLocal('+213 550 12 34 56'))->toBe('0550123456')
        ->and(Phone::formatLocal('+213 550 12 34 56'))->toBe('0550 12 34 56')
        ->and(Phone::whatsappUrl('0550 12 34 56'))->toBe('https://wa.me/213550123456')
        ->and(Phone::isMobile('0770 11 22 33'))->toBeTrue();
});

test('landlines are accepted in every format and stored the same way as mobiles', function () {
    foreach (['021 23 45 67', '+213 21 23 45 67', '0021321234567', '+213 (0)21 23 45 67', '21321234567', '021234567'] as $phone) {
        expect(Phone::normalize($phone))->toBe('21321234567');
    }

    expect(Phone::normalize('041 33 44 55'))->toBe('21341334455')
        ->and(Phone::normalize('029 88 77 66'))->toBe('21329887766')
        ->and(Phone::toE164('021 23 45 67'))->toBe('+21321234567')
        ->and(Phone::toLocal('21321234567'))->toBe('021234567')
        ->and(Phone::formatLocal('21321234567'))->toBe('021 23 45 67')
        ->and(Phone::formatLocal('+213 41 33 44 55'))->toBe('041 33 44 55');
});

test('a landline is not a mobile, so it gets no WhatsApp link', function () {
    expect(Phone::isMobile('021 23 45 67'))->toBeFalse()
        ->and(Phone::whatsappUrl('021 23 45 67'))->toBeNull()
        ->and(Phone::isMobile('not a phone'))->toBeFalse()
        ->and(Phone::isMobile(null))->toBeFalse()
        ->and(Phone::whatsappUrl(null))->toBeNull();
});

test('invalid input is rejected', function () {
    expect(Phone::normalize('12345'))->toBeNull()
        ->and(Phone::normalize(''))->toBeNull()
        ->and(Phone::normalize(null))->toBeNull()
        ->and(Phone::normalize('+33 6 12 34 56 78'))->toBeNull()
        // A mobile with a digit missing, a landline with one too many, an area code that does not exist.
        ->and(Phone::normalize('055 012 345'))->toBeNull()
        ->and(Phone::normalize('021 23 45 678'))->toBeNull()
        ->and(Phone::normalize('019 00 00 00'))->toBeNull();
});
