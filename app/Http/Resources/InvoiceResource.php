<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Services\PublicImageStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'contact_id' => $this->contact_id,
            'amount' => (string) $this->amount,
            'due_date' => $this->due_date?->format('Y-m-d'),
            'description' => $this->description,
            'status' => $this->status,
            'contact' => $this->whenLoaded('contact', function (): ?array {
                if ($this->contact === null) {
                    return null;
                }

                return [
                    'id' => $this->contact->id,
                    'name' => $this->contact->name,
                    'email' => $this->contact->email,
                    'phone' => $this->contact->phone,
                    'company' => $this->contact->company,
                    'profile_image_url' => PublicImageStorageService::toRelativeUrl($this->contact->profile_image_path),
                ];
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
