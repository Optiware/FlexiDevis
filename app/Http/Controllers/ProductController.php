<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index()
    {
        $produits = Product::where('id_utilisateur', auth()->id())
            ->orderByRaw('stock_actuel <= seuil_alerte DESC')
            ->orderBy('designation')
            ->get();

        return view('products.index', compact('produits'));
    }

    public function create()
    {
        return view('products.create');
    }

    public function store(Request $request)
    {
        $donnees = $request->validate($this->reglesProduit());
        $donnees['tva'] ??= 20.00;
        $donnees['seuil_alerte'] ??= 5;

        Product::create([
            'id_utilisateur' => auth()->id(),
            ...$donnees,
        ]);

        return redirect()->route('products.index')->with('success', 'Produit ajouté au stock.');
    }

    public function show($id)
    {
        $product = Product::where('id_produit', $id)
            ->where('id_utilisateur', auth()->id())
            ->firstOrFail();

        return view('products.show', compact('product'));
    }

    public function edit($id)
    {
        $product = Product::where('id_produit', $id)
            ->where('id_utilisateur', auth()->id())
            ->firstOrFail();

        return view('products.edit', compact('product'));
    }

    public function update(Request $request, $id)
    {
        $product = Product::where('id_produit', $id)
            ->where('id_utilisateur', auth()->id())
            ->firstOrFail();

        $donnees = $request->validate($this->reglesProduit());
        // Conserve les valeurs existantes si les champs optionnels sont vides (colonnes NOT NULL).
        $donnees['tva'] ??= $product->tva;
        $donnees['seuil_alerte'] ??= $product->seuil_alerte;

        $product->update($donnees);

        return redirect()->route('products.index')->with('success', 'Produit modifié avec succès.');
    }

    public function destroy($id)
    {
        $product = Product::where('id_produit', $id)
            ->where('id_utilisateur', auth()->id())
            ->firstOrFail();

        $product->delete();
        return back()->with('success', 'Produit supprimé.');
    }

    public function import(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $file = $request->file('csv_file');
        $handle = fopen($file->getPathname(), 'r');
        if ($handle === false) {
            return back()->withErrors(['csv_file' => 'Impossible de lire le fichier CSV.']);
        }

        try {
            DB::transaction(function () use ($handle) {
                fgetcsv($handle, 0, ';'); // En-tête
                $numeroLigne = 1;

                while (($data = fgetcsv($handle, 0, ';')) !== false) {
                    $numeroLigne++;
                    if (count($data) < 4) {
                        continue;
                    }

                    $reference = trim((string) $data[0]);
                    $ligne = [
                        'reference'    => $reference !== '' ? $reference : null,
                        'designation'  => trim((string) $data[1]),
                        'prix_ht'      => str_replace(',', '.', trim((string) $data[2])),
                        'stock_actuel' => trim((string) $data[3]),
                        'seuil_alerte' => isset($data[4]) && trim((string) $data[4]) !== ''
                            ? trim((string) $data[4])
                            : null,
                    ];

                    $validateur = Validator::make($ligne, $this->reglesProduit());
                    if ($validateur->fails()) {
                        throw ValidationException::withMessages([
                            'csv_file' => "Ligne {$numeroLigne} invalide : " . $validateur->errors()->first(),
                        ]);
                    }

                    $valide = $validateur->validated();

                    // Sans référence, on crée toujours un nouveau produit sans écraser les précédents.
                    if ($valide['reference'] === null) {
                        Product::create([
                            'id_utilisateur' => auth()->id(),
                            'reference'      => null,
                            'designation'    => $valide['designation'],
                            'description'    => null,
                            'prix_ht'        => $valide['prix_ht'],
                            'tva'            => 20.00,
                            'stock_actuel'   => (int) $valide['stock_actuel'],
                            'seuil_alerte'   => (int) ($valide['seuil_alerte'] ?? 5),
                        ]);
                        continue;
                    }

                    // Avec référence : met à jour stock/prix sans écraser description ni TVA existantes.
                    $existant = Product::where('id_utilisateur', auth()->id())
                        ->where('reference', $valide['reference'])
                        ->first();

                    if ($existant) {
                        $existant->update([
                            'designation'  => $valide['designation'],
                            'prix_ht'      => $valide['prix_ht'],
                            'stock_actuel' => (int) $valide['stock_actuel'],
                            'seuil_alerte' => (int) ($valide['seuil_alerte'] ?? $existant->seuil_alerte),
                        ]);
                    } else {
                        Product::create([
                            'id_utilisateur' => auth()->id(),
                            'reference'      => $valide['reference'],
                            'designation'    => $valide['designation'],
                            'description'    => null,
                            'prix_ht'        => $valide['prix_ht'],
                            'tva'            => 20.00,
                            'stock_actuel'   => (int) $valide['stock_actuel'],
                            'seuil_alerte'   => (int) ($valide['seuil_alerte'] ?? 5),
                        ]);
                    }
                }
            });
        } finally {
            fclose($handle);
        }

        return back()->with('success', 'Importation CSV réussie !');
    }

    private function reglesProduit(): array
    {
        return [
            'reference'    => 'nullable|string|max:255',
            'designation'  => 'required|string|max:255',
            'description'  => 'nullable|string|max:2000',
            'prix_ht'      => 'required|numeric|min:0|max:99999999.99',
            'tva'          => 'nullable|numeric|min:0|max:100',
            'stock_actuel' => 'required|integer',
            'seuil_alerte' => 'nullable|integer|min:0',
        ];
    }
}
