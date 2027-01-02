<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Clients\ClientAttributes;
use App\Actions\Clients\CreateClient;
use App\Actions\Clients\DeleteClient;
use App\Actions\Clients\UpdateClient;
use App\Data\AttachmentData;
use App\Data\ClientFiltersData;
use App\Data\ClientOptionData;
use App\Data\ClientRowData;
use App\Data\ClientShowData;
use App\Data\ContactData;
use App\Data\ContractData;
use App\Data\DueRowData;
use App\Data\InteractionData;
use App\Data\NoteData;
use App\Data\PaymentRowData;
use App\Data\ServiceRowData;
use App\Data\TagData;
use App\Enums\AttachmentKind;
use App\Enums\ClientKind;
use App\Enums\ClientLifecycle;
use App\Enums\ClientSource;
use App\Enums\Direction;
use App\Enums\DueKind;
use App\Enums\DueStatus;
use App\Enums\EventCategory;
use App\Enums\InteractionChannel;
use App\Enums\InteractionOutcome;
use App\Enums\Language;
use App\Enums\NoteKind;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\ClientRequest;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Interaction;
use App\Models\Note;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Queries\ClientIndexQuery;
use App\Queries\ClientTimelineQuery;
use App\Queries\PaymentAccountOptionsQuery;
use App\Queries\ServiceFormOptions;
use App\Support\Money;
use App\Support\PaidThrough;
use App\Support\Vault\VaultPanel;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(Request $request, ClientIndexQuery $query): Response
    {
        $this->authorize('viewAny', Client::class);

        $actor = $this->actor($request);
        $filters = ClientFiltersData::fromRequest($request);
        $clients = $query->handle($filters, $actor);

        return Inertia::render('clients/Index', [
            'clients' => $clients->getCollection()
                ->map(fn (Client $client): ClientRowData => ClientRowData::fromClient($client, $actor))
                ->values()
                ->all(),
            'total' => $clients->total(),
            'page' => $clients->currentPage(),
            'perPage' => $clients->perPage(),
            'sort' => $filters->sort,
            'direction' => $filters->direction,
            'filters' => $filters,
            'canImport' => $actor->can('import', Client::class),
            'canCreate' => $actor->can('create', Client::class),
            'canSeeMoney' => $actor->can('view-billing'),
            ...$this->formOptions($actor),
        ]);
    }

    public function show(Request $request, Client $client, ClientTimelineQuery $timeline, ServiceFormOptions $serviceOptions, VaultPanel $vault): Response
    {
        $this->authorize('view', $client);

        $actor = $this->actor($request);
        $billing = $actor->can('view-billing');

        $contacts = $client->contacts()->orderByRaw('left_on is not null')->orderByDesc('is_primary')->orderBy('name')->get();
        $notes = $client->notes()->with('author:id,name')->where(fn ($query) => $query->where('pinned', true)->orWhere('kind', NoteKind::Warning->value))->latest()->get();
        $followUps = $client->interactions()
            ->openFollowUps()
            ->with(['client:id,name', 'contact:id,name', 'followUpUser:id,name'])
            ->orderBy('follow_up_on')
            ->get();
        $lastInteraction = $client->interactions()->max('occurred_at');

        $billingProps = $billing ? $this->billing($client, $actor) : null;
        $services = $actor->can('viewAny', Service::class)
            ? $client->services()->with(['client:id,name', 'assignee:id,name', 'supplier:id,name'])->orderBy('name')->get()
            : null;
        $paidThrough = $services === null ? [] : PaidThrough::forServices($services->map(fn (Service $service): int => $service->id)->all());

        return Inertia::render('clients/Show', [
            'client' => ClientShowData::fromClient($client, $actor),
            // The due actions read these from the page, wherever a due row is shown.
            'paymentAccounts' => $billingProps['paymentAccounts'] ?? [],
            'paymentDefaults' => $billingProps['paymentDefaults'] ?? [],
            'contacts' => $contacts->map(fn (Contact $contact): ContactData => ContactData::fromContact($contact))->values()->all(),
            'notes' => $notes->map(fn (Note $note): NoteData => NoteData::fromNote($note, $actor))->values()->all(),
            'followUps' => $followUps->map(fn (Interaction $interaction): InteractionData => InteractionData::fromInteraction($interaction))->values()->all(),
            'attachments' => $client->attachments()->with('uploader:id,name')->latest()->get()
                ->map(fn (Attachment $attachment): AttachmentData => AttachmentData::fromAttachment($attachment, $actor))
                ->values()
                ->all(),
            'pinnedEvents' => $timeline->pinned($actor, $client),
            'keyMoments' => $timeline->keyMoments($actor, $client),
            'facts' => [
                'contactsCount' => $contacts->whereNull('left_on')->count(),
                'lastInteractionAt' => $lastInteraction === null ? null : CarbonImmutable::parse((string) $lastInteraction, 'UTC')->toIso8601String(),
                'liveServicesCount' => $services?->filter(fn (Service $service): bool => $service->status->isLive())->count(),
            ],
            // Null when the viewer does not see services: the tab is not shown.
            'services' => $services?->map(fn (Service $service): ServiceRowData => ServiceRowData::fromService($service, $paidThrough[$service->id] ?? null))->values()->all(),
            'serviceForm' => $actor->can('create', Service::class) ? $serviceOptions->handle($actor, $client) : null,
            'billing' => $billingProps,
            'users' => User::query()->where('active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all(),
            'eventCategories' => array_map(fn (EventCategory $category): array => [
                'value' => $category->value,
                'label' => $category->label(),
            ], array_values(array_filter(EventCategory::cases(), fn (EventCategory $category): bool => $billing || $category !== EventCategory::Billing))),
            'channels' => self::options(InteractionChannel::cases()),
            'outcomes' => self::options(InteractionOutcome::cases()),
            'noteKinds' => self::options([NoteKind::Note, NoteKind::Decision, NoteKind::Warning]),
            'attachmentKinds' => self::options(AttachmentKind::cases()),
            // The Credentials tab (VLT-05): never a secret, only a count without vault access.
            'vault' => $vault->forClient($actor, $client),
            ...$this->formOptions($actor),
        ]);
    }

    public function store(ClientRequest $request, CreateClient $create): RedirectResponse
    {
        $this->authorize('create', Client::class);

        $actor = $this->actor($request);
        $client = $create->handle(
            $actor,
            ClientAttributes::from($request->validated(), $actor->can('viewLegal', Client::class)),
            $this->tags($request),
        );

        return to_route('clients.show', $client, 303)->with('success', __('Client created.'));
    }

    public function update(ClientRequest $request, Client $client, UpdateClient $update): RedirectResponse
    {
        $this->authorize('update', $client);

        $actor = $this->actor($request);
        $update->handle(
            $actor,
            $client,
            ClientAttributes::from($request->validated(), $actor->can('viewLegal', Client::class)),
            $request->has('tags') ? $this->tags($request) : null,
        );

        return to_route('clients.show', $client, 303)->with('success', __('Client updated.'));
    }

    public function destroy(Client $client, DeleteClient $delete): RedirectResponse
    {
        $this->authorize('delete', $client);

        try {
            $delete->handle($client);
        } catch (ValidationException $exception) {
            return back(303)->with('error', collect($exception->errors())->flatten()->first());
        }

        return to_route('clients.index', [], 303)->with('success', __('Client deleted.'));
    }

    /**
     * Contracts, open dues, payments and totals: only for people who see money.
     *
     * @return array<string, mixed>
     */
    private function billing(Client $client, User $actor): array
    {
        $contracts = $client->contracts()
            ->visibleTo($actor)
            ->withParties()
            ->orderByDesc('starts_on')
            ->get();

        $openDues = $client->dues()
            ->visibleTo($actor)
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->withParties()
            ->with('postponements.user:id,name')
            ->orderByRaw('due_on is null')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        $payments = Payment::query()
            ->visibleTo($actor)
            ->whereHas('due', fn ($query) => $query->where('client_id', $client->id))
            ->with(['due.client:id,name', 'account:id,name,office_id,type', 'recorder:id,name'])
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // Company-wide like the dues, so it agrees with what they show as paid. The payment
        // list above stays limited to the accounts the viewer may see.
        $collected = Payment::query()
            ->notReversed()
            ->whereHas('due', fn ($query) => $query->visibleTo($actor)->where('client_id', $client->id)->where('direction', Direction::In->value))
            ->select([
                DB::raw('COALESCE(SUM(amount_cents), 0) AS total'),
                DB::raw("COALESCE(SUM(CASE WHEN method = '".PaymentMethod::Historical->value."' THEN amount_cents ELSE 0 END), 0) AS before_khazna"),
            ])
            ->first();
        $totalCollected = (int) ($collected?->getAttribute('total') ?? 0);
        $beforeKhazna = (int) ($collected?->getAttribute('before_khazna') ?? 0);

        $openBalance = (int) $openDues->where('direction', Direction::In)->sum(fn (Due $due): int => $due->remainingCents());
        $nextDue = $openDues->where('direction', Direction::In)->whereNotNull('due_on')->first();
        $paymentOptions = app(PaymentAccountOptionsQuery::class)->handle($actor, [$client->id]);

        return [
            'contracts' => $contracts
                ->map(fn (Contract $contract): ContractData => ContractData::fromContract($contract, $actor))
                ->values()
                ->all(),
            'openDues' => $openDues
                ->map(fn (Due $due): DueRowData => DueRowData::fromDue($due, $actor))
                ->values()
                ->all(),
            'payments' => $payments
                ->map(fn (Payment $payment): PaymentRowData => PaymentRowData::fromPayment($payment, $actor))
                ->values()
                ->all(),
            'totalCollectedCents' => $totalCollected,
            'totalCollectedFormatted' => Money::fromCents($totalCollected)->format(),
            'beforeKhaznaFormatted' => $beforeKhazna > 0 ? Money::fromCents($beforeKhazna)->format() : null,
            'openBalanceCents' => $openBalance,
            'openBalanceFormatted' => Money::fromCents($openBalance)->format(),
            'nextDueOn' => $nextDue?->due_on?->toDateString(),
            'paymentAccounts' => $paymentOptions['accounts'],
            'paymentDefaults' => $paymentOptions['defaults'],
            'canCreateDue' => $actor->can('create', Due::class),
            'canImportHistory' => $actor->can('recordHistory', Due::class),
            'dueKinds' => self::options(DueKind::cases()),
            'dueDirections' => self::options(Direction::cases()),
        ];
    }

    /**
     * Choices for the client form.
     *
     * @return array<string, mixed>
     */
    private function formOptions(User $actor): array
    {
        return [
            'kinds' => self::options(ClientKind::cases()),
            'lifecycles' => self::options(ClientLifecycle::cases()),
            'sources' => self::options(ClientSource::cases()),
            'languages' => self::options(Language::cases()),
            'allTags' => Tag::query()->orderBy('name')->get()->map(fn (Tag $tag): TagData => TagData::fromTag($tag))->all(),
            'wilayas' => Client::query()->whereNotNull('wilaya')->distinct()->orderBy('wilaya')->pluck('wilaya')->all(),
            'clientOptions' => Client::query()->orderBy('name')->get(['id', 'name', 'code'])
                ->map(fn (Client $client): ClientOptionData => ClientOptionData::fromClient($client))->all(),
            'canEditLegal' => $actor->can('viewLegal', Client::class),
        ];
    }

    /** @return list<string> */
    private function tags(ClientRequest $request): array
    {
        $tags = $request->validated('tags');

        return is_array($tags) ? array_values(array_filter($tags, 'is_string')) : [];
    }

    /**
     * @param  array<int, \BackedEnum&object{value: string}>  $cases
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $cases): array
    {
        return array_values(array_map(fn ($case): array => [
            'value' => (string) $case->value,
            'label' => method_exists($case, 'label') ? $case->label() : (string) $case->value,
        ], $cases));
    }
}
