<?php

use App\Models\Concerns\HasVisibility;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

class VisibilityFixture extends Model
{
    use HasVisibility;

    protected $table = 'visibility_fixtures';

    public $timestamps = false;
}

class OfficelessVisibilityFixture extends VisibilityFixture
{
    public function visibilityOfficeColumn(): ?string
    {
        return null;
    }
}

beforeEach(function () {
    Schema::create('visibility_fixtures', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->unsignedBigInteger('office_id')->nullable();
    });

    DB::table('visibility_fixtures')->insert([
        ['name' => 'office 1 / first', 'office_id' => 1],
        ['name' => 'office 1 / second', 'office_id' => 1],
        ['name' => 'office 2 / first', 'office_id' => 2],
        ['name' => 'office 2 / second', 'office_id' => 2],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('visibility_fixtures');
});

function visibleNames(User $user, string $model = VisibilityFixture::class): array
{
    return $model::query()->visibleTo($user)->orderBy('id')->pluck('name')->all();
}

test('unrestricted users of every role see every office', function () {
    expect(visibleNames(User::factory()->owner()->create()))->toHaveCount(4)
        ->and(visibleNames(User::factory()->finance()->create()))->toHaveCount(4)
        ->and(visibleNames(User::factory()->accountManager()->create()))->toHaveCount(4);
});

test('an office restriction filters every model that uses the scope, for every role', function () {
    $restrictedFinance = User::factory()->finance()->forOffice(1)->create();
    $restrictedManager = User::factory()->accountManager()->forOffice(2)->create();

    expect(visibleNames($restrictedFinance))->toBe([
        'office 1 / first',
        'office 1 / second',
    ])->and(visibleNames($restrictedManager))->toBe([
        'office 2 / first',
        'office 2 / second',
    ]);
});

test('a model without an office column is never filtered', function () {
    $restricted = User::factory()->accountManager()->forOffice(1)->create();

    expect(visibleNames($restricted, OfficelessVisibilityFixture::class))->toHaveCount(4);
});

test('the user model itself uses the office scope', function () {
    $restricted = User::factory()->finance()->forOffice(1)->create();
    User::factory()->finance()->forOffice(2)->create();

    $ids = User::query()->visibleTo($restricted)->pluck('id')->all();

    expect($ids)->toContain($restricted->id)
        ->and($ids)->toHaveCount(1);
});
