<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation rules for PageSectionRequest.
 *
 * Supports text/textarea sections, public image uploads, private-storage
 * video uploads (or external HTTPS / local asset links), and inline editable
 * content-list card groups.
 */
class PageSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Keep only real uploads in the media groups.
     *
     * The image uploader used to post a hidden `images[<key>]_current`
     * companion holding the existing asset path. PHP parses that field name as
     * `images[<key>]`, so the path arrived in the images array and the
     * `images.*` image rule rejected it, silently failing the save on every
     * page with a filled image field (home, about, team, careers, blog,
     * contact). The field is gone from the markup; this keeps a browser that
     * still has the old page cached from failing the same way, and it means an
     * empty or non-file value can never be validated as an upload.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        foreach (['images', 'videos'] as $group) {
            $fields = $this->input($group);

            if (! is_array($fields)) {
                continue;
            }

            $uploads = $this->file($group, []);
            $kept = [];

            foreach ($fields as $key => $value) {
                if (isset($uploads[$key])) {
                    $kept[$key] = $value;
                }
            }

            $this->merge([$group => $kept]);
        }
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'sections' => ['required', 'array'],
            'sections.*' => ['nullable', 'string', 'max:20000'],
            'images' => ['nullable', 'array'],
            'images.*' => ['nullable', 'image', 'max:4096'],
            'videos' => ['nullable', 'array'],
            'videos.*' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime,video/ogg', 'max:102400'],
            'lists' => ['nullable', 'array'],
            'lists.*' => ['nullable', 'array'],
            'lists.*.*.title' => ['nullable', 'string', 'max:255'],
            'lists.*.*.body' => ['nullable', 'string', 'max:5000'],
            'lists.*.*.meta' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * Human-readable field names so a rejected upload names the field the
     * editor shows instead of the internal section key.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (array_keys((array) $this->input('images', [])) as $key) {
            $attributes['images.'.$key] = 'image "'.str_replace('_', ' ', (string) $key).'"';
        }

        foreach (array_keys((array) $this->input('videos', [])) as $key) {
            $attributes['videos.'.$key] = 'video "'.str_replace('_', ' ', (string) $key).'"';
        }

        return $attributes;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'images.*.image' => 'The :attribute must be an image file (PNG, JPG, WEBP, SVG or GIF).',
            'images.*.max' => 'The :attribute must be smaller than 4 MB.',
            'videos.*.mimetypes' => 'The :attribute must be an MP4, WebM, MOV or OGG video.',
            'videos.*.max' => 'The :attribute must be smaller than 100 MB.',
        ];
    }
}
