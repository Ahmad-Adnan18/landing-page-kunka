<?php

namespace App\Support;

/**
 * Shared validation rules and Indonesian error messages across admin forms.
 */
class ValidationRules
{
    /**
     * WhatsApp number starting with 62 and 10 to 15 digits total.
     *
     * @return list<string>
     */
    public static function whatsappNumber(bool $required = false): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'string',
            'regex:/^62[0-9]{8,13}$/',
        ]));
    }

    /**
     * HTTPS URL rule (mandatory https:// prefix per PRD).
     *
     * @return list<string>
     */
    public static function httpsUrl(bool $required = false, int $max = 500): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'string',
            "max:{$max}",
            'url',
            'starts_with:https://',
        ]));
    }

    /**
     * YouTube URL rule accepting youtube.com or youtu.be links with an 11-char ID.
     *
     * @return list<string>
     */
    public static function youtubeUrl(bool $required = true): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'string',
            'max:255',
            'url',
            'regex:/^https?:\/\/((www\.|m\.)?youtube\.com\/(watch\?.*v=|embed\/|shorts\/|live\/)|youtu\.be\/)[A-Za-z0-9_-]{11}/i',
        ]));
    }

    /**
     * Image upload rule: JPG, PNG, or WebP up to 8 MB.
     *
     * @return list<string>
     */
    public static function imageUpload(bool $required = false, int $maxKb = 8192): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'image',
            'mimes:jpg,jpeg,png,webp',
            "max:{$maxKb}",
        ]));
    }

    /**
     * Brochure upload rule: PDF up to 5 MB.
     *
     * @return list<string>
     */
    public static function pdfUpload(bool $required = false): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'file',
            'mimes:pdf',
            'max:5120',
        ]));
    }

    /**
     * Standard Indonesian validation messages.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'email' => ':attribute harus berupa alamat email yang valid.',
            'unique' => ':attribute sudah digunakan.',
            'url' => ':attribute harus berupa tautan URL yang valid.',
            'starts_with' => ':attribute wajib diawali https://.',
            'integer' => ':attribute harus berupa angka bulat.',
            'boolean' => ':attribute harus berupa pilihan ya atau tidak.',
            'in' => 'Pilihan :attribute tidak valid.',
            'min' => ':attribute minimal :min.',
            'max.string' => ':attribute maksimal :max karakter.',
            'max.file' => 'Ukuran :attribute maksimal :max KB.',
            'image' => ':attribute harus berupa file gambar.',
            'mimes' => 'Format :attribute tidak didukung.',
            'confirmed' => 'Konfirmasi :attribute tidak cocok.',
            'wa_number.regex' => 'Nomor WhatsApp harus berupa angka, diawali 62, dan terdiri dari 10–15 digit.',
            'wa_psb_number.regex' => 'Nomor WhatsApp harus berupa angka, diawali 62, dan terdiri dari 10–15 digit.',
            'youtube_url.regex' => 'Tautan video hanya boleh berasal dari youtube.com atau youtu.be yang valid.',
        ];
    }

    /**
     * Indonesian attribute labels.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => 'nama',
            'email' => 'email',
            'password' => 'kata sandi',
            'role' => 'peran',
            'title' => 'judul',
            'slug' => 'slug',
            'body' => 'isi berita',
            'cover' => 'gambar sampul',
            'category' => 'kategori',
            'image' => 'gambar',
            'slide_images.*' => 'gambar slide carousel',
            'site_logo' => 'logo situs',
            'banner_image' => 'gambar banner',
            'brochure' => 'brosur PDF',
            'wa_number' => 'nomor WhatsApp',
            'wa_psb_number' => 'nomor WhatsApp PSB',
            'target_url' => 'tautan web donasi',
            'maps_embed_url' => 'tautan embed peta',
            'maps_link_url' => 'tautan Google Maps',
            'youtube_url' => 'tautan YouTube',
            'year' => 'tahun ajaran',
            'question' => 'pertanyaan',
            'answer' => 'jawaban',
            'time_range' => 'rentang waktu',
            'activity' => 'kegiatan',
        ];
    }
}
