<?php

use App\Enums\Role;
use App\Models\Account;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Who may open which screen or download, for every role. One row per GET route.
 *
 * O = owner, F = finance, M = account manager, T = technical. A role in the list gets the
 * page; every other role gets 403. Add a row when you add a route, and the test tells you
 * the day a role starts seeing something it should not (or stops seeing what it should).
 *
 * {client}, {contract}, {employee}, {account} and {user} are filled with fresh records.
 * Verified by hand in the browser on 2026-12-04 (QA pass, all four roles).
 */
const MATRIX = [
    // Overview
    '/' => 'OFMT',
    '/dues' => 'OFM',              // technical is sent back to Today instead of a 403
    '/renewals' => 'OFM',
    '/dashboard' => 'OFM',
    '/forecast' => 'OF',
    '/reports/cash' => 'OF',

    // Clients
    '/clients' => 'OFMT',
    '/clients/{client}' => 'OFMT',
    '/clients/{client}/timeline' => 'OFMT',
    '/clients/import' => 'OF',
    '/clients/import/template' => 'OF',
    '/clients/data-quality' => 'OFM',
    '/follow-ups' => 'OFMT',

    // Billing
    '/contracts' => 'OFM',
    '/contracts/{contract}' => 'OFM',
    '/contracts/{contract}/past-periods' => 'OF',
    '/contracts/current-periods' => 'OF',

    // Services
    '/services' => 'OFMT',
    '/services/options' => 'OFMT',
    '/services/classify' => 'O',
    '/services/non-payment' => 'OFM',
    '/catalog' => 'O',
    '/deadlines' => 'OFMT',
    '/monitors' => 'OFMT',

    // Vault
    '/vault/access-log' => 'O',
    '/vault/offboarding/{user}' => 'O',

    // Money
    '/accounts' => 'OF',
    '/accounts/{account}' => 'OF',
    '/accounts/transfers' => 'OF',
    '/accounts/entries' => 'OF',
    '/accounts/reconcile' => 'OF',
    '/suppliers' => 'OF',
    '/categories' => 'OF',

    // Team
    '/employees' => 'O',
    '/employees/{employee}' => 'O',
    '/payroll/close' => 'O',
    '/payroll/adjustments' => 'O',
    '/attendance/presence' => 'OF',
    '/attendance/sessions' => 'OF',
    '/attendance/summary' => 'OF',
    '/attendance/corrections' => 'O',
    '/attendance/leave' => 'OF',
    '/attendance/holidays' => 'OF',
    '/attendance/settings' => 'OF',

    // Admin
    '/users' => 'O',
    '/offices' => 'O',
    '/settings' => 'O',
    '/audit-log' => 'O',

    // Everyone's own pages
    '/notifications' => 'OFMT',
    '/search?q=abc' => 'OFMT',
    '/settings/profile' => 'OFMT',
    '/settings/notifications' => 'OFMT',
    '/settings/appearance' => 'OFMT',
    '/work' => 'OFMT',

    // Downloads (Excel, PDF, CSV)
    '/clients/export' => 'OFMT',
    '/services/export' => 'OFMT',
    '/dues/export' => 'OFM',
    '/contracts/export' => 'OFM',
    '/clients/{client}/statement' => 'OFM',
    '/accounts/{account}/statement' => 'OF',
    '/accounts/{account}/statement/export' => 'OF',
    '/reports/cash/export' => 'OF',
    '/reports/monthly-summary' => 'OF',
    '/attendance/sessions/export' => 'OF',
    '/attendance/summary/export' => 'OF',
    '/attendance/summary/{employee}/export' => 'OF',
    '/attendance/summary/{employee}/pdf' => 'OF',
    '/employees/{employee}/payslip' => 'O',
];

/** Routes that answer a role they refuse with a redirect instead of a 403. */
const REDIRECTED = [
    '/dues' => [Role::Technical->value => '/'],
];

/** Routes that check access first and then answer 404 when there is nothing to show (a fresh employee has no payslip). */
const NOTHING_TO_SHOW = [
    '/employees/{employee}/payslip',
];

dataset('matrix', fn (): array => collect(MATRIX)
    ->mapWithKeys(fn (string $allowed, string $uri): array => [$uri => [$uri, $allowed]])
    ->all());

test('each role opens exactly the screens it should', function (string $uri, string $allowed) {
    $letters = [
        Role::Owner->value => 'O',
        Role::Finance->value => 'F',
        Role::AccountManager->value => 'M',
        Role::Technical->value => 'T',
    ];

    $url = strtr($uri, [
        '{client}' => Client::factory()->create()->id,
        '{contract}' => Contract::factory()->create()->id,
        '{employee}' => Employee::factory()->create()->id,
        '{account}' => Account::factory()->create()->id,
        '{user}' => User::factory()->create()->id,
    ]);

    $wrong = [];

    foreach (Role::cases() as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]));

        $status = $this->get($url)->getStatusCode();
        $expected = match (true) {
            str_contains($allowed, $letters[$role->value]) => in_array($uri, NOTHING_TO_SHOW, true) ? 404 : 200,
            isset(REDIRECTED[$uri][$role->value]) => 302,
            default => 403,
        };

        if ($status !== $expected) {
            $wrong[] = "{$role->value} got {$status}, expected {$expected}";
        }
    }

    expect($wrong)->toBe([], "{$uri}: ".implode('; ', $wrong));
})->with('matrix');

test('guests cannot open the home screen', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});
