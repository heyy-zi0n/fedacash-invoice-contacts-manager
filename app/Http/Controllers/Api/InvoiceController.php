<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\ContactCacheService;
use App\Services\InvoiceCacheService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceCacheService $invoiceCache,
        private readonly ContactCacheService $contactCache
    ) {}

    /**
     * Display a paginated, filterable, searchable listing of invoices with eager-loaded contacts (cached for 60s).
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(Invoice::STATUSES)],
            'contact_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:180'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $status = isset($validated['status']) ? mb_strtolower(trim((string) $validated['status'])) : '';
        $contactId = isset($validated['contact_id']) ? (int) $validated['contact_id'] : null;
        $search = trim((string) ($validated['search'] ?? ''));
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 10);

        $filters = [
            'status' => $status,
            'contact_id' => $contactId,
            'search' => $search,
        ];

        $payload = $this->invoiceCache->rememberList(
            $filters,
            $page,
            $perPage,
            function () use ($status, $contactId, $search, $page, $perPage, $request): array {
                $query = Invoice::query()->with('contact');

                if ($status !== '') {
                    $query->where('status', $status);
                }

                if ($contactId !== null) {
                    $query->where('contact_id', $contactId);
                }

                if ($search !== '') {
                    $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                    $pattern = "%{$escaped}%";

                    $query->where(function (Builder $builder) use ($pattern): void {
                        $builder->whereRaw("description LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereHas('contact', function (Builder $contactQuery) use ($pattern): void {
                                $contactQuery->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern])
                                    ->orWhereRaw("company LIKE ? ESCAPE '!'", [$pattern]);
                            });
                    });
                }

                $paginator = $query
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->paginate($perPage, ['*'], 'page', $page);

                $lastPage = max(1, $paginator->lastPage());
                $currentPage = $paginator->currentPage();

                return [
                    'data' => InvoiceResource::collection($paginator->getCollection())->resolve($request),
                    'meta' => [
                        'current_page' => $currentPage,
                        'from' => $paginator->firstItem(),
                        'last_page' => $lastPage,
                        'per_page' => $paginator->perPage(),
                        'to' => $paginator->lastItem(),
                        'total' => $paginator->total(),
                    ],
                    'links' => [
                        'first' => $this->buildRelativePageUrl(1, $perPage, $status, $contactId, $search),
                        'last' => $this->buildRelativePageUrl($lastPage, $perPage, $status, $contactId, $search),
                        'prev' => $currentPage > 1
                            ? $this->buildRelativePageUrl($currentPage - 1, $perPage, $status, $contactId, $search)
                            : null,
                        'next' => $paginator->hasMorePages()
                            ? $this->buildRelativePageUrl($currentPage + 1, $perPage, $status, $contactId, $search)
                            : null,
                    ],
                    'message' => 'Invoices retrieved successfully.',
                ];
            }
        );

        return response()->json($payload);
    }

    /**
     * Store a newly created invoice and invalidate invoice & contact caches.
     */
    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        $invoice = Invoice::query()->create($request->validated());
        $invoice->load('contact');

        $this->invoiceCache->invalidate();
        $this->contactCache->invalidate();

        return response()->json([
            'data' => (new InvoiceResource($invoice))->resolve($request),
            'message' => 'Invoice created successfully.',
        ], 201);
    }

    /**
     * Display the specified invoice with its eager-loaded contact details.
     */
    public function show(Request $request, Invoice $invoice): JsonResponse
    {
        $invoice->load('contact');

        return response()->json([
            'data' => (new InvoiceResource($invoice))->resolve($request),
            'message' => 'Invoice retrieved successfully.',
        ]);
    }

    /**
     * Update the specified invoice and invalidate affected caches only when an actual change occurs.
     */
    public function update(UpdateInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validated();

        if ($validated !== []) {
            $invoice->fill($validated);

            if ($invoice->isDirty()) {
                $contactIdChanged = $invoice->isDirty('contact_id');
                $invoice->save();

                $this->invoiceCache->invalidate();

                if ($contactIdChanged) {
                    $this->contactCache->invalidate();
                }
            }
        }

        $invoice->load('contact');

        return response()->json([
            'data' => (new InvoiceResource($invoice))->resolve($request),
            'message' => 'Invoice updated successfully.',
        ]);
    }

    /**
     * Remove the specified invoice and invalidate invoice & contact caches.
     */
    public function destroy(Invoice $invoice): JsonResponse
    {
        $invoice->delete();

        $this->invoiceCache->invalidate();
        $this->contactCache->invalidate();

        return response()->json([
            'data' => null,
            'message' => 'Invoice deleted successfully.',
        ]);
    }

    /**
     * Build a host-independent relative pagination link preserving active filter parameters.
     */
    private function buildRelativePageUrl(
        int $page,
        int $perPage,
        string $status,
        ?int $contactId,
        string $search
    ): string {
        $query = [
            'page' => $page,
            'per_page' => $perPage,
        ];

        if ($status !== '') {
            $query['status'] = $status;
        }

        if ($contactId !== null) {
            $query['contact_id'] = $contactId;
        }

        if ($search !== '') {
            $query['search'] = $search;
        }

        return '/api/v1/invoices?'.http_build_query($query);
    }
}
