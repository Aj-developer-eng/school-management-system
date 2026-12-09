<?php

namespace App\Http\Requests\SchoolClass;

use Illuminate\Foundation\Http\FormRequest;

class UploadPapersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('classes.upload-papers') ?? false;
    }

    public function rules(): array
    {
        return [
            'papers' => ['required', 'array', 'min:1', 'max:10'],
            // PDF, Word documents and images — the type is derived from the
            // file's actual content, not from the uploaded file name.
            'papers.*' => ['file', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp,gif', 'max:20480'],
            'date_of_upload' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'papers.required' => 'Select at least one paper to upload.',
            'papers.min' => 'Select at least one paper to upload.',
            'papers.max' => 'You can upload up to 10 papers at a time.',
            'papers.*.mimes' => 'Only PDF, Word (doc/docx) and image (jpg/jpeg/png/webp/gif) files are allowed.',
            'papers.*.max' => 'Each file must be smaller than 20 MB.',
        ];
    }
}
