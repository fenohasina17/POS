<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyPeriod;
use App\Models\CompanyRestaurant;
use App\Models\Terminal;
use App\Services\BrandingService;
use App\Services\CompanyAttributionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sociétés gérées par le siège : chacune donne son nom, son logo et sa
 * couleur aux caisses de ses points de vente.
 */
class CompanyController extends Controller
{
    // SVG refusé : il peut embarquer des scripts. Dimensions bornées : une
    // image très compressée peut occuper des centaines de Mo une fois ouverte.
    private const IMAGE_RULES = 'bail|file|mimes:jpg,jpeg,png,webp|max:2048|dimensions:min_width=32,min_height=32,max_width=2000,max_height=2000';
    private const COLOR_RULES = ['string', 'regex:/^#[0-9a-fA-F]{6}$/'];

    private const MESSAGES = [
        'mimes'               => 'Image JPG, PNG ou WebP attendue (le SVG n\'est pas accepté).',
        'max.file'            => 'Image trop lourde (2 Mo maximum).',
        'uploaded'            => 'Image trop lourde (2 Mo maximum).',
        'dimensions'          => 'Dimensions de l\'image : entre 32 et 2000 pixels de côté.',
        'primary_color.regex' => 'Couleur invalide (format attendu : #d81f33).',
        'name.required'       => 'Le nom de la société est obligatoire.',
        'name.unique'         => 'Une société porte déjà ce nom.',
        'name.max'            => 'Nom trop long (60 caractères maximum).',
        'logo.required'       => 'Le logo est obligatoire.',
    ];

    public function __construct(private BrandingService $branding, private CompanyAttributionService $attribution)
    {
    }

    /** GET /api/companies */
    public function index(): JsonResponse
    {
        $assigned = CompanyRestaurant::pluck('company_id', 'restaurant_id');
        $known = CompanyPeriod::whereNotNull('company_id')->distinct()->pluck('restaurant_id')->flip();

        return response()->json([
            'companies'   => Company::orderBy('name')->get()->map(fn (Company $c) => $this->format($c)),
            // Tous les points de vente connus, avec leur société éventuelle.
            'restaurants' => Terminal::distinct()->pluck('restaurant_id')
                ->merge($assigned->keys())
                ->map(fn ($id) => (string) $id)
                ->filter()
                ->unique()
                ->sort(SORT_NATURAL)
                ->values()
                ->map(fn (string $id) => [
                    'restaurant_id' => $id,
                    'company_id' => $assigned[$id] ?? null,
                    // A déjà eu une société : ses ventes passées lui restent.
                    'has_history' => $known->has($id),
                ]),
        ]);
    }

    /**
     * Essai sans rien enregistrer : couleur tirée du logo, rendu du ticket,
     * nuances du thème.
     * POST /api/companies/preview
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'logo'          => 'nullable|' . self::IMAGE_RULES,
            'ticket_logo'   => 'nullable|' . self::IMAGE_RULES,
            'primary_color' => ['nullable', ...self::COLOR_RULES],
        ], self::MESSAGES);

        $result = ['warnings' => []];

        if ($logo = $request->file('logo')) {
            $contents = $this->screenLogo($logo, 'logo');
            $result['logo'] = BrandingService::dataUrl($contents);
            $result['suggested_color'] = $this->branding->dominantColor($contents);
            if ($this->branding->isTooLight($contents)) {
                $result['warnings'][] = 'Ce logo est presque blanc : il sera invisible sur les écrans clairs de la caisse. Envoyez plutôt sa version en couleur.';
            }
        }

        if ($source = $request->file('ticket_logo') ?? $request->file('logo')) {
            $ticket = $this->ticketLogo($source->get(), 'ticket_logo');
            $result['ticket_logo'] = BrandingService::dataUrl($ticket);
            $ink = $this->branding->inkRatio($ticket);
            if ($ink < 0.03) {
                $result['warnings'][] = 'Le logo du ticket est presque vide : vérifiez l\'aperçu ou envoyez un logo de ticket séparé.';
            } elseif ($ink > 0.85) {
                $result['warnings'][] = 'Le logo du ticket est presque entièrement noir : vérifiez l\'aperçu ou envoyez un logo de ticket séparé.';
            }
        }

        if ($color = $request->input('primary_color') ?? $result['suggested_color'] ?? null) {
            $result['palette'] = $this->branding->palette($color);
        }

        return response()->json($result);
    }

    /** POST /api/companies */
    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new Company(), 201);
    }

    /** PUT /api/companies/{company} (POST + _method=PUT pour l'envoi de fichiers) */
    public function update(Request $request, Company $company): JsonResponse
    {
        if ($company->archived_at) {
            return response()->json(['message' => 'Société archivée : réactivez-la avant de la modifier.'], 422);
        }

        return $this->save($request, $company, 200);
    }

    /**
     * DELETE /api/companies/{company} — ses caisses reprennent l'identité
     * d'origine. Une société qui a des ventes est archivée : elle reste
     * disponible dans les rapports.
     */
    public function destroy(Company $company): JsonResponse
    {
        $archived = DB::transaction(function () use ($company) {
            $this->attribution->assign($company, []);

            if ($company->hasActivity()) {
                $company->forceFill(['archived_at' => $company->archived_at ?? now()])->save();

                return true;
            }
            $company->delete();

            return false;
        });

        return response()->json([
            'archived' => $archived,
            'message'  => $archived ? 'Société archivée : ses ventes restent dans les rapports.' : 'Société supprimée.',
        ]);
    }

    /** POST /api/companies/{company}/restore */
    public function restore(Company $company): JsonResponse
    {
        $company->forceFill(['archived_at' => null])->save();

        return response()->json($this->format($company));
    }

    /**
     * Sociétés proposées par le sélecteur du dashboard, selon les droits.
     * GET /api/company-options
     */
    public function options(Request $request): JsonResponse
    {
        $allowed = $request->user()->allowedCompanyIds();

        return response()->json([
            'restricted' => $allowed !== null,
            'companies'  => Company::when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
                ->orderByRaw('archived_at IS NOT NULL')
                ->orderBy('name')
                ->get(['id', 'name', 'archived_at'])
                ->map(fn (Company $c) => ['id' => $c->id, 'name' => $c->name, 'archived' => $c->archived_at !== null]),
        ]);
    }

    /**
     * Identité du point de vente, lue par sa caisse (pos:sync-catalog).
     * GET /api/branding?restaurant_id=111&version=…
     *
     * Les images ne sont renvoyées que si la version a changé.
     */
    public function branding(Request $request): JsonResponse
    {
        $data = $request->validate([
            'restaurant_id' => 'required|string|max:100',
            'version'       => 'nullable|string|max:40',
        ]);

        $company = CompanyRestaurant::with('company')->find($data['restaurant_id'])?->company;
        $branding = $company?->branding();
        $version = $branding ? sha1(json_encode($branding)) : null;

        if ($version === ($data['version'] ?? null)) {
            return response()->json(['version' => $version, 'unchanged' => true]);
        }

        return response()->json(['version' => $version, 'company' => $branding]);
    }

    private function save(Request $request, Company $company, int $status): JsonResponse
    {
        $data = $request->validate([
            'name'              => ['required', 'string', 'max:60', Rule::unique('companies')->ignore($company->id)],
            'primary_color'     => ['required', ...self::COLOR_RULES],
            'logo'              => ($company->exists ? 'nullable|' : 'required|') . self::IMAGE_RULES,
            'ticket_logo'       => 'nullable|' . self::IMAGE_RULES,
            'ticket_logo_reset' => 'nullable|boolean',
            'restaurants'       => 'nullable|array|max:1000',
            'restaurants.*'     => 'string|distinct|max:100',
            'corrections'       => 'nullable|array|max:1000',
            'corrections.*'     => 'string|max:100',
        ], self::MESSAGES);

        $company->name = trim($data['name']);
        $company->primary_color = strtolower($data['primary_color']);

        if ($logo = $request->file('logo')) {
            $company->logo = BrandingService::dataUrl($this->screenLogo($logo, 'logo'));
        }

        if ($ticket = $request->file('ticket_logo')) {
            $company->ticket_logo = BrandingService::dataUrl($this->ticketLogo($ticket->get(), 'ticket_logo'));
            $company->ticket_logo_custom = true;
        } elseif ($request->boolean('ticket_logo_reset') || ($logo && !$company->ticket_logo_custom)) {
            $source = $logo?->get() ?? BrandingService::fromDataUrl($company->logo);
            $company->ticket_logo = BrandingService::dataUrl($this->ticketLogo($source, 'logo'));
            $company->ticket_logo_custom = false;
        }

        DB::transaction(function () use ($company, $data) {
            $company->save();
            // Un point de vente coché ici quitte la société où il était.
            $this->attribution->assign($company, $data['restaurants'] ?? [], $data['corrections'] ?? []);
        });

        return response()->json($this->format($company->fresh()), $status);
    }

    private function format(Company $company): array
    {
        return [
            'id'                 => $company->id,
            'name'               => $company->name,
            'primary_color'      => $company->primary_color,
            'palette'            => $this->branding->palette($company->primary_color),
            'logo'               => $company->logo,
            'ticket_logo'        => $company->ticket_logo,
            'ticket_logo_custom' => $company->ticket_logo_custom,
            'archived'           => $company->archived_at !== null,
            'has_activity'       => $company->hasActivity(),
            'restaurants'        => $company->restaurants()->pluck('restaurant_id')->sort(SORT_NATURAL)->values(),
        ];
    }

    private function screenLogo(UploadedFile $file, string $field): string
    {
        return $this->branding->screenLogo($file->get()) ?? $this->unreadable($field);
    }

    private function ticketLogo(string $contents, string $field): string
    {
        return $this->branding->ticketLogo($contents) ?? $this->unreadable($field);
    }

    private function unreadable(string $field): never
    {
        throw ValidationException::withMessages([$field => 'Image illisible.']);
    }
}
