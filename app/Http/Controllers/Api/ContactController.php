<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactRequest;
use App\Http\Requests\UpdateContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Services\ContactCacheService;
use App\Services\InvoiceCacheService;
use App\Services\PublicImageStorageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
    public function __construct(
        private readonly ContactCacheService $contactCache,
        private readonly InvoiceCacheService $invoiceCache,
        private readonly PublicImageStorageService $imageStorage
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
     * Store a newly created contact (with optional profile_image) and invalidate cached contact listings.
     */
    public function store(StoreContactRequest $request): JsonResponse
    {
        $attributes = $request->contactAttributes();

        if ($request->hasFile('profile_image')) {
            $contact = null;

            $this->imageStorage->storeAndReplace(
                $request->file('profile_image'),
                'contacts',
                'profile_image',
                function (string $newPath) use ($attributes, &$contact): ?string {
                    $created = Contact::query()->create([
                        ...$attributes,
                        'profile_image_path' => $newPath,
                    ]);

                    $contact = Contact::query()
                        ->whereKey($created->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    return null;
                }
            );
        } else {
            $contact = Contact::query()->create($attributes);
        }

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
     * Update the specified contact (with optional profile_image) and invalidate contact & invoice caches
     * only when an actual modification occurs.
     */
    public function update(UpdateContactRequest $request, Contact $contact): JsonResponse
    {
        $attributes = $request->contactAttributes();
        $hasModified = false;

        if ($request->hasFile('profile_image')) {
            $this->imageStorage->storeAndReplace(
                $request->file('profile_image'),
                'contacts',
                'profile_image',
                function (string $newPath) use ($contact, $attributes): ?string {
                    $locked = Contact::query()
                        ->whereKey($contact->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $previousPath = $locked->profile_image_path;

                    $locked->update([
                        ...$attributes,
                        'profile_image_path' => $newPath,
                    ]);

                    return $previousPath;
                }
            );

            $hasModified = true;
        } elseif ($attributes !== []) {
            $contact->fill($attributes);

            if ($contact->isDirty()) {
                $contact->save();
                $hasModified = true;
            }
        }

        $contact->refresh()->loadCount('invoices');

        if ($hasModified) {
            $this->contactCache->invalidate();
            $this->invoiceCache->invalidate();
        }

        return response()->json([
            'data' => (new ContactResource($contact))->resolve($request),
            'message' => 'Contact updated successfully.',
        ]);
    }

    /**
     * Remove the specified contact inside a row-locked transaction if no invoices are linked to it,
     * and delete its profile image file only after the transaction commits.
     */
    public function destroy(Contact $contact): JsonResponse
    {
        /** @var array{deleted: bool, previous_image_path: ?string} $result */
        $result = DB::transaction(function () use ($contact): array {
            $locked = Contact::query()
                ->whereKey($contact->id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousImagePath = $locked->profile_image_path;

            if ($locked->invoices()->exists()) {
                return [
                    'deleted' => false,
                    'previous_image_path' => null,
                ];
            }

            try {
                $locked->delete();
            } catch (QueryException) {
                return [
                    'deleted' => false,
                    'previous_image_path' => null,
                ];
            }

            return [
                'deleted' => true,
                'previous_image_path' => $previousImagePath,
            ];
        });

        if (! $result['deleted']) {
            return response()->json([
                'message' => 'Cannot delete this contact because one or more invoices are linked to it.',
            ], 409);
        }

        $this->imageStorage->deleteFile($result['previous_image_path']);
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
