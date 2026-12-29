<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\ProductImageService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ProductController extends Controller
{
    private const RELATIONS = ['category:id,name', 'companies:id'];

    // Absents de l'envoi = réglage des sociétés inchangé.
    private const COMPANY_RULES = [
        'all_companies'     => 'sometimes|required|boolean',
        'companies'         => 'required_if_declined:all_companies|array|max:1000',
        'companies.*.id'    => 'required|integer|distinct|exists:companies,id',
        'companies.*.price' => 'nullable|numeric|min:0|max:99999999',
    ];

    private const MESSAGES = [
        'companies.required_if_declined' => 'Choisissez au moins une société, ou « Toutes les sociétés ».',
        'companies.*.price.*'            => 'Prix de société invalide.',
    ];

    public function index(): JsonResponse
    {
        return response()->json(
            Product::with(self::RELATIONS)->orderBy('name')->get()->map(fn (Product $p) => $this->format($p))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ref'         => 'required|string|max:20|unique:products,ref',
            'name'        => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'price'       => 'required|numeric|min:0',
            'size'        => 'nullable|string|max:50',
        ] + self::COMPANY_RULES, self::MESSAGES);

        $product = DB::transaction(function () use ($data) {
            $product = Product::create(Arr::except($data, 'companies'));
            $this->saveCompanies($product, $data);

            return $product;
        });

        return response()->json($this->format($product->fresh()), 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'ref'         => "sometimes|required|string|max:20|unique:products,ref,{$product->id}",
            'name'        => 'sometimes|required|string|max:255',
            'category_id' => 'sometimes|required|exists:categories,id',
            'price'       => 'sometimes|required|numeric|min:0',
            'size'        => 'nullable|string|max:50',
        ] + self::COMPANY_RULES, self::MESSAGES);

        DB::transaction(function () use ($product, $data) {
            $product->update(Arr::except($data, 'companies'));
            $this->saveCompanies($product, $data);
        });

        return response()->json($this->format($product->fresh()));
    }

    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json(['message' => 'Produit supprimé.']);
    }

    /**
     * Importe/met à jour le catalogue depuis un fichier Excel (.xlsx).
     * Upsert par "ref" — ne supprime jamais une ligne absente du fichier
     * (évite un vidage accidentel du catalogue sur un réimport partiel).
     * Colonnes attendues : Référence, Nomenclature, Catégorie, Taille, Prix de vente (Ar)
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls',
        ]);

        $rows = Excel::toArray([], $request->file('file'))[0];
        $header = array_map('trim', $rows[0] ?? []);

        $col = fn(string $name) => array_search($name, $header, true);
        $iRef      = $col('Référence');
        $iName     = $col('Nomenclature');
        $iCategory = $col('Catégorie');
        $iSize     = $col('Taille');
        $iPrice    = $col('Prix de vente (Ar)');

        if ($iRef === false || $iName === false || $iCategory === false || $iPrice === false) {
            return response()->json(['message' => 'Colonnes attendues manquantes (Référence, Nomenclature, Catégorie, Prix de vente (Ar)).'], 422);
        }

        $created = 0;
        $updated = 0;
        $categoryCache = [];

        foreach (array_slice($rows, 1) as $row) {
            $ref = trim((string) ($row[$iRef] ?? ''));
            if ($ref === '') {
                continue;
            }

            $categoryName = trim((string) ($row[$iCategory] ?? ''));
            if (! isset($categoryCache[$categoryName])) {
                $categoryCache[$categoryName] = Category::firstOrCreate(['name' => $categoryName])->id;
            }

            $existing = Product::where('ref', $ref)->first();

            Product::updateOrCreate(
                ['ref' => $ref],
                [
                    'name'        => trim((string) ($row[$iName] ?? '')),
                    'category_id' => $categoryCache[$categoryName],
                    'size'        => $iSize !== false ? (trim((string) ($row[$iSize] ?? '')) ?: null) : null,
                    'price'       => (float) ($row[$iPrice] ?? 0),
                ]
            );

            $existing ? $updated++ : $created++;
        }

        return response()->json(['created' => $created, 'updated' => $updated]);
    }

    /**
     * Ajoute ou remplace la photo d'un produit.
     * POST /api/catalog-products/{product}/image
     */
    public function uploadImage(Request $request, Product $product, ProductImageService $images): JsonResponse
    {
        $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $file = $request->file('image');
        $images->store($product, $file->get(), $file->extension());

        return response()->json($this->format($product->fresh()));
    }

    /**
     * GET /api/catalog-products/{product}/image — aperçu dans l'écran Catalogue.
     */
    public function showImage(Product $product)
    {
        if (!$product->image || !Storage::disk('local')->exists($product->image)) {
            return response()->json(['message' => 'Aucune photo pour ce produit.'], 404);
        }

        return Storage::disk('local')->response($product->image);
    }

    /**
     * DELETE /api/catalog-products/{product}/image
     */
    public function deleteImage(Product $product, ProductImageService $images): JsonResponse
    {
        $images->remove($product);

        return response()->json($this->format($product->fresh()));
    }

    /** Sociétés qui vendent le produit et leur prix (vide = prix commun). */
    private function saveCompanies(Product $product, array $data): void
    {
        if (!isset($data['companies'])) {
            return;
        }

        $product->refresh();
        $rows = collect($data['companies'])
            // Vendu partout : seule une société avec son propre prix compte.
            ->reject(fn ($c) => $product->all_companies && !isset($c['price']))
            ->mapWithKeys(fn ($c) => [$c['id'] => ['price' => $c['price'] ?? null]]);

        $product->companies()->sync($rows);
    }

    private function format(Product $product): array
    {
        $product->loadMissing(self::RELATIONS);

        return Arr::except($product->toArray(), 'companies') + [
            'companies' => $product->companies->map(fn ($c) => ['id' => $c->id, 'price' => $c->pivot->price])->values(),
        ];
    }
}
