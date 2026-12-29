<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CompanyRestaurant;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogController extends Controller
{
    /**
     * Catalogue consommé par chaque caisse POS (pos:sync-catalog).
     * GET /api/catalog?restaurant_id=111
     *
     * La caisse reçoit les produits de sa société, à son prix, et dans
     * « removed » les références qu'elle ne doit plus vendre. Une caisse
     * ancienne n'envoie pas son point de vente : catalogue complet, prix commun.
     *
     * Pas de logique incrémentale : ~162 lignes = quelques Ko, c'est côté
     * POS que la comparaison avant/après détermine ce qui a changé.
     */
    public function index(Request $request): JsonResponse
    {
        $restaurantId = $request->validate(['restaurant_id' => 'nullable|string|max:100'])['restaurant_id'] ?? null;
        $companyId = $restaurantId === null ? null : CompanyRestaurant::find($restaurantId)?->company_id;

        $all = Product::with(['category:id,name,price_editable', 'companies:id'])->orderBy('name')->get();
        [$sold, $removed] = $all->partition(fn (Product $p) => $restaurantId === null || $p->isSoldBy($companyId));

        // category exposée par nom, pas par id : l'id de Central n'a aucun
        // sens dans la base locale de chaque caisse, qui doit retrouver/créer
        // sa propre catégorie par nom.
        $products = $sold->values()
            ->map(fn (Product $p) => [
                'ref'      => $p->ref,
                'name'     => $p->name,
                'category' => $p->category?->name,
                'price'    => $p->priceFor($companyId),
                // Règle portée par la catégorie, recopiée sur chaque produit :
                // une caisse d'une version antérieure ignore simplement la clé.
                'price_editable' => (bool) $p->category?->price_editable,
                // Empreinte de la photo : la caisse ne la retélécharge
                // (GET /api/catalog/images/{ref}) que si elle a changé.
                'image_hash'     => $p->image_hash,
            ]);

        return response()->json([
            'categories' => Category::orderBy('name')->pluck('name'),
            'products'   => $products,
        ] + ($restaurantId === null ? [] : ['removed' => $removed->pluck('ref')->values()]));
    }

    /**
     * Photo d'un produit, téléchargée par les caisses.
     * GET /api/catalog/images/{ref}
     */
    public function image(string $ref): StreamedResponse|JsonResponse
    {
        $product = Product::where('ref', $ref)->first();

        if (!$product?->image || !Storage::disk('local')->exists($product->image)) {
            return response()->json(['message' => 'Aucune photo pour ce produit.'], 404);
        }

        return Storage::disk('local')->response($product->image, null, [
            'X-Image-Hash' => $product->image_hash,
        ]);
    }
}
