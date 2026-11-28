<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Services\ContactCacheService;
use App\Services\InvoiceCacheService;
use App\Services\PublicImageStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContactProfileImageController extends Controller
{
    public function __construct(
        private readonly PublicImageStorageService $imageStorage,
        private readonly ContactCacheService $contactCache,
        private readonly InvoiceCacheService $invoiceCache
    ) {}

    /**
     * Upload or replace a contact's profile image (JPG, PNG, or sanitized SVG, max 2 MB).
     */
    public function store(Request $request, Contact $contact): JsonResponse
    {
        $request->validate([
            'profile_image' => PublicImageStorageService::validationRules(true),
        ]);

        $this->imageStorage->storeAndReplace(
            $request->file('profile_image'),
            'contacts',
            'profile_image',
            function (string $newPath) use ($contact): ?string {
                $locked = Contact::query()
                    ->whereKey($contact->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $previousPath = $locked->profile_image_path;

                $locked->update([
                    'profile_image_path' => $newPath,
                ]);

                return $previousPath;
            }
        );

        $contact->refresh()->loadCount('invoices');
        $this->contactCache->invalidate();
        $this->invoiceCache->invalidate();

        return response()->json([
            'data' => (new ContactResource($contact))->resolve($request),
            'message' => 'Contact profile image uploaded successfully.',
        ]);
    }

    /**
     * Remove a contact's profile image and clean up the stored file after transaction commit.
     */
    public function destroy(Request $request, Contact $contact): JsonResponse
    {
        /** @var ?string $previousPath */
        $previousPath = DB::transaction(function () use ($contact): ?string {
            $locked = Contact::query()
                ->whereKey($contact->id)
                ->lockForUpdate()
                ->firstOrFail();

            $previous = $locked->profile_image_path;

            if ($previous !== null) {
                $locked->update([
                    'profile_image_path' => null,
                ]);
            }

            return $previous;
        });

        if ($previousPath !== null) {
            $this->imageStorage->deleteFile($previousPath);
            $this->contactCache->invalidate();
            $this->invoiceCache->invalidate();
        }

        $contact->refresh()->loadCount('invoices');

        return response()->json([
            'data' => (new ContactResource($contact))->resolve($request),
            'message' => 'Contact profile image removed successfully.',
        ]);
    }
}
