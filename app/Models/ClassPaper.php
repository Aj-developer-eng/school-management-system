<?php

namespace App\Models;

use App\Traits\HasAuditFields;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClassPaper extends Model
{
    use HasAuditFields;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'school_class_id',
        'file_path',
        'original_name',
        'mime_type',
        'size',
        'date_of_upload',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'date_of_upload' => 'date',
        ];
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * Whether the stored file is a PDF or a Word document.
     */
    public function isSupportedDocument(): bool
    {
        return in_array(strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION)), ['pdf', 'doc', 'docx'], true);
    }

    /**
     * Whether the stored file is an image (jpg/jpeg/png/webp/gif).
     */
    public function isImage(): bool
    {
        return in_array(strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    /**
     * Whether the stored file is one of the now-supported class paper types
     * (PDF, Word document or image).
     */
    public function isSupportedFile(): bool
    {
        return $this->isSupportedDocument() || $this->isImage();
    }
}