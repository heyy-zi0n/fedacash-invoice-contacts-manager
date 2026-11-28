<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Services\PublicImageStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CompanySettingController extends Controller
{
    public function __construct(
        private readonly PublicImageStorageService $imageStorage
    ) {}

    /**
     * Retrieve the current company settings and root-relative public logo URL.
     */
    public function show(): JsonResponse
    {
        $setting = CompanySetting::singleton();

        return response()->json([
            'data' => $this->formatSetting($setting),
            'message' => 'Company settings retrieved successfully.',
        ]);
    }

    /**
     * Upload or replace the company logo (JPG, PNG, or sanitized SVG, max 2 MB).
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate([
            'logo' => PublicImageStorageService::validationRules(true),
        ]);

        // Ensure the singleton record exists prior to locking it inside the replacement transaction
        CompanySetting::singleton();

        $updatedSetting = null;

        $this->imageStorage->storeAndReplace(
            $request->file('logo'),
            'company',
            'logo',
            function (string $newPath) use (&$updatedSetting): ?string {
                $locked = CompanySetting::query()
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->firstOrFail();

                $previousPath = $locked->company_logo_path;

                $locked->update([
                    'company_logo_path' => $newPath,
                ]);

                $updatedSetting = $locked->fresh();

                return $previousPath;
            }
        );

        return response()->json([
            'data' => $this->formatSetting($updatedSetting ?? CompanySetting::singleton()),
            'message' => 'Company logo uploaded successfully.',
        ]);
    }

    /**
     * Remove the current company logo from database settings and public storage.
     */
    public function deleteLogo(): JsonResponse
    {
        CompanySetting::singleton();

        $updatedSetting = null;

        /** @var ?string $previousPath */
        $previousPath = DB::transaction(function () use (&$updatedSetting): ?string {
            $locked = CompanySetting::query()
                ->lockForUpdate()
                ->orderBy('id')
                ->firstOrFail();

            $previous = $locked->company_logo_path;

            if ($previous !== null) {
                $locked->update([
                    'company_logo_path' => null,
                ]);
            }

            $updatedSetting = $locked->fresh();

            return $previous;
        });

        if ($previousPath !== null) {
            $this->imageStorage->deleteFile($previousPath);
        }

        return response()->json([
            'data' => $this->formatSetting($updatedSetting ?? CompanySetting::singleton()),
            'message' => 'Company logo removed successfully.',
        ]);
    }

    /**
     * Format the singleton CompanySetting model for API responses without exposing internal paths.
     *
     * @return array<string, mixed>
     */
    private function formatSetting(CompanySetting $setting): array
    {
        return [
            'company_logo_url' => PublicImageStorageService::toRelativeUrl($setting->company_logo_path),
            'updated_at' => $setting->updated_at?->toISOString(),
        ];
    }
}
