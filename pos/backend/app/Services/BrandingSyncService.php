<?php

namespace App\Services;

use App\Models\Branding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Récupère du Central le nom, le logo et les couleurs de la société à
 * laquelle ce point de vente est rattaché.
 */
class BrandingSyncService
{
    private const SHADES = ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900', '950'];

    /**
     * Retourne true si l'identité a changé. Au moindre problème (Central
     * injoignable, trop ancien, réponse invalide), l'identité en place est
     * conservée et la synchro suivante réessaie.
     */
    public function pull(): bool
    {
        $centralUrl = rtrim((string) config('sync.central_url', ''), '/');
        if ($centralUrl === '') {
            return false;
        }

        $current = Branding::first();

        try {
            $response = Http::withToken(config('sync.api_key', ''))
                ->timeout(30)
                ->acceptJson()
                ->get("{$centralUrl}/api/branding", array_filter([
                    'restaurant_id' => config('sync.restaurant_id'),
                    'version'       => $current?->version,
                ]));
        } catch (\Throwable $e) {
            Log::warning('BrandingSyncService: erreur réseau', ['error' => $e->getMessage()]);

            return false;
        }

        // 404 = Central sans gestion des sociétés : rien à signaler.
        if ($response->status() === 404) {
            return false;
        }

        $data = $response->json();
        if (!$response->successful() || !is_array($data) || !array_key_exists('version', $data)) {
            Log::warning('BrandingSyncService: réponse inattendue', ['status' => $response->status()]);

            return false;
        }

        if ($data['version'] === $current?->version) {
            return false;
        }

        // Point de vente détaché de sa société : retour à l'identité d'origine.
        if ($data['version'] === null) {
            Branding::query()->delete();

            return true;
        }

        $branding = $this->validated($data);
        if (!$branding) {
            Log::warning('BrandingSyncService: identité refusée (contenu invalide)');

            return false;
        }

        DB::transaction(function () use ($branding) {
            Branding::query()->delete();
            Branding::create($branding);
        });

        return true;
    }

    // Ces valeurs finissent dans des styles et des images à l'écran et sur le
    // ticket : seul le format attendu est accepté.
    private function validated(array $data): ?array
    {
        $png = function (string $attribute, mixed $value, \Closure $fail) {
            $prefix = 'data:image/png;base64,';
            $contents = is_string($value) && str_starts_with($value, $prefix)
                ? base64_decode(substr($value, strlen($prefix)), true)
                : false;
            $info = $contents ? @getimagesizefromstring($contents) : false;
            if (!$info || $info[2] !== IMAGETYPE_PNG) {
                $fail('PNG attendu.');
            }
        };

        $rules = [
            'version'             => 'required|string|max:40',
            'company.name'        => 'required|string|max:255',
            'company.logo'        => ['required', 'max:3000000', $png],
            'company.ticket_logo' => ['required', 'max:1000000', $png],
        ];
        foreach (self::SHADES as $shade) {
            $rules["company.palette.{$shade}"] = ['required', 'string', 'regex:/^\d{1,3} \d{1,3} \d{1,3}$/D'];
        }

        if (Validator::make($data, $rules)->fails()) {
            return null;
        }

        $company = $data['company'];

        return [
            'version'     => $data['version'],
            'name'        => $company['name'],
            'palette'     => array_intersect_key($company['palette'], array_flip(self::SHADES)),
            'logo'        => $company['logo'],
            'ticket_logo' => $company['ticket_logo'],
        ];
    }
}
