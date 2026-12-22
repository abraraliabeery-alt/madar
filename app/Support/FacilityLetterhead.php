<?php

namespace App\Support;

use App\Models\Facility;
use Illuminate\Support\Facades\Storage;

/**
 * Official document letterhead for a facility: logo + company identity in the
 * page header and address/contact/social in the page footer. Rendered as
 * Chrome headerTemplate/footerTemplate so it repeats on every A4 page.
 */
class FacilityLetterhead
{
    public function __construct(private readonly Facility $facility) {}

    public static function for(Facility $facility): static
    {
        return new static($facility);
    }

    public function headerHtml(?string $documentTitle = null): string
    {
        return view('pdf.official-header', [
            'facility' => $this->facility,
            'logoDataUri' => $this->logoDataUri(),
            'primary' => $this->primary(),
            'documentTitle' => $documentTitle,
        ])->render();
    }

    public function footerHtml(): string
    {
        return view('pdf.official-footer', [
            'facility' => $this->facility,
            'primary' => $this->primary(),
            'social' => $this->social(),
        ])->render();
    }

    private function primary(): string
    {
        $primary = (string) ($this->facility->primary_color ?: '');

        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $primary) ? $primary : '#0d9488';
    }

    /** @return array<string, string> */
    private function social(): array
    {
        return array_filter([
            'facebook' => $this->facility->facebook_url,
            'twitter' => $this->facility->twitter_url,
            'instagram' => $this->facility->instagram_url,
            'linkedin' => $this->facility->linkedin_url,
        ]);
    }

    private function logoDataUri(): ?string
    {
        $path = $this->facility->getRawOriginal('logo_path');

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        try {
            $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';
            $binary = Storage::disk('public')->get($path);

            return $binary ? 'data:' . $mime . ';base64,' . base64_encode($binary) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
