<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactRequest;
use App\Http\Requests\UpdateContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Services\ContactCacheService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function __construct(
        private readonly ContactCacheService $contactCache
    ) {}

    /**
     * Display a paginated, searchable listing of contacts (cached for 60 seconds).
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:180'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 10);

        $payload = $this->contactCache->rememberList(
            $search,
            $page,
            $perPage,
            function () use ($search, $page, $perPage, $request): array {
                $query = Contact::query()->withCount('invoices');

                if ($search !== '') {
                    $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                    $pattern = "%{$escaped}%";

                    $query->where(function (Builder $builder) use ($pattern): void {
                        $builder->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("company LIKE ? ESCAPE '!'", [$pattern]);
                    });
                }

                $paginator = $query
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->paginate($perPage, ['*'], 'page', $page);

                $lastPage = max(1, $paginator->lastPage());
                $currentPage = $paginator->currentPage();

                return [
                    'data' => ContactResource::collection($paginator->getCollection())->resolve($request),
                    'meta' => [
                        'current_page' => $currentPage,
                        'from' => $paginator->firstItem(),
                        'last_page' => $lastPage,
                        'per_page' => $paginator->perPage(),
                        'to' => $paginator->lastItem(),
                        'total' => $paginator->total(),
                    ],
                    'links' => [
                        'first' => $this->buildRelativePageUrl(1, $perPage, $search),
                        'last' => $this->buildRelativePageUrl($lastPage, $perPage, $search),
                        'prev' => $currentPage > 1
                            ? $this->buildRelativePageUrl($currentPage - 1, $perPage, $search)
                            : null,
                        'next' => $paginator->hasMorePages()
                            ? $this->buildRelativePageUrl($currentPage + 1, $perPage, $search)
                            : null,
                    ],
                    'message' => 'Contacts retrieved successfully.',
                ];
            }
        );

        return response()->json($payload);
    }

    /**
     * Store a newly created contact and invalidate cached contact listings.
     */
    public function store(StoreContactRequest $request): JsonResponse
    {
        $contact = Contact::query()->create($request->validated());
        $contact->setAttribute('invoices_count', 0);

        $this->contactCache->invalidate();

        return response()->json([
            'data' => (new ContactResource($contact))->resolve($request),
            'message' => 'Contact created successfully.',
        ], 201);
    }

    /**
     * Display the specified contact with its linked invoice count.
     */
    public function show(Request $request, Contact $contact): JsonResponse
    {
        $contact->loadCount('invoices');

        return response()->json([
            'data' => (new ContactResource($contact))->resolve($request),
            'message' => 'Contact retrieved successfully.',
        ]);
    }

    /**
     * Update the specified contact and invalidate cached contact listings.
     */
    public function update(UpdateContactRequest $request, Contact $contact): JsonResponse
    {
        $contact->update($request->validated());
        $contact->loadCount('invoices');

        $this->contactCache->invalidate();

        return response()->json([
            'data' => (new ContactResource($contact))->resolve($request),
            'message' => 'Contact updated successfully.',
        ]);
    }

    /**
     * Remove the specified contact if no invoices are linked to it.
     */
    public function destroy(Contact $contact): JsonResponse
    {
        if ($contact->invoices()->exists()) {
            return response()->json([
                'message' => 'Cannot delete this contact because one or more invoices are linked to it.',
            ], 409);
        }

        try {
            $contact->delete();
        } catch (QueryException) {
            return response()->json([
                'message' => 'Cannot delete this contact because one or more invoices are linked to it.',
            ], 409);
        }

        $this->contactCache->invalidate();

        return response()->json([
            'data' => null,
            'message' => 'Contact deleted successfully.',
        ]);
    }

    /**
     * Build a host-independent relative pagination link preserving per_page and search parameters.
     */
    private function buildRelativePageUrl(int $page, int $perPage, string $search): string
    {
        $query = [
            'page' => $page,
            'per_page' => $perPage,
        ];

        if ($search !== '') {
            $query['search'] = $search;
        }

        return '/api/v1/contacts?'.http_build_query($query);
    }
}
