<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\SchoolClass
 */
class SchoolClassResource extends JsonResource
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
            'name' => $this->name,
            'code' => $this->code,
            'level' => $this->level,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
            'active_from_session' => $this->whenLoaded('activeFromSession', function () {
                return [
                    'id' => $this->activeFromSession->id,
                    'name' => $this->activeFromSession->name,
                ];
            }),
            'teacher_count' => $this->whenCounted('teacherSubjectAssignments'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
