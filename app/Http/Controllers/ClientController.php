<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(): View
    {
        $mesClients = auth()->user()->clients;
        return view('clients.index', compact('mesClients'));
    }

    public function create(): View
    {
        return view('clients.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $donnees = $request->validate($this->reglesClient());

        Client::create([
            'id_utilisateur' => auth()->id(),
            ...$donnees,
        ]);

        return redirect()->route('clients.index')->with('success', 'Client créé avec succès.');
    }

    public function show(string $id): View
    {
        $client = Client::where('id_client', $id)
            ->where('id_utilisateur', auth()->id())
            ->with(['documents' => function ($query) {
                $query->orderBy('created_at', 'desc');
            }])
            ->firstOrFail();

        $totalAchat = $client->documents
            ->where('type_document', 'Facture')
            ->whereIn('statut', ['Valide', 'Paye', 'Accepte'])
            ->sum('total_ttc');

        return view('clients.show', compact('client', 'totalAchat'));
    }

    public function edit(string $id): View
    {
        $client = Client::where('id_client', $id)
            ->where('id_utilisateur', auth()->id())
            ->firstOrFail();

        return view('clients.edit', compact('client'));
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $client = Client::where('id_client', $id)
            ->where('id_utilisateur', auth()->id())
            ->firstOrFail();

        $donnees = $request->validate($this->reglesClient());
        $client->update($donnees);

        return redirect()->route('clients.index')->with('success', 'Client mis à jour.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $client = Client::where('id_client', $id)
            ->where('id_utilisateur', auth()->id())
            ->firstOrFail();

        // Les documents partent avec le client (cascade) ; leurs logos ensuite, s'ils ne servent plus.
        $logos = $client->documents->pluck('logo_path')->filter()->unique();

        $client->delete();

        foreach ($logos as $logo) {
            DocumentController::supprimerLogoSiInutilise($logo);
        }

        return redirect()->route('clients.index')->with('success', 'Client supprimé avec succès.');
    }

    public function import(Request $request): RedirectResponse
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
                    $valeurs = array_map(
                        fn ($v) => ($v = trim((string) $v)) === '' ? null : $v,
                        $data
                    );

                    if (empty($valeurs[0]) && empty($valeurs[2])) {
                        continue;
                    }

                    $clientData = [
                        'nom'            => $valeurs[0] ?? null,
                        'prenom'         => $valeurs[1] ?? null,
                        'raison_sociale' => $valeurs[2] ?? null,
                        'email'          => $valeurs[3] ?? null,
                        'telephone'      => $valeurs[4] ?? null,
                        'adresse'        => $valeurs[5] ?? null,
                        'code_postal'    => $valeurs[6] ?? null,
                        'ville'          => $valeurs[7] ?? null,
                        'siret'          => $valeurs[8] ?? null,
                    ];

                    $validateur = Validator::make($clientData, $this->reglesClient());
                    if ($validateur->fails()) {
                        throw ValidationException::withMessages([
                            'csv_file' => "Ligne {$numeroLigne} invalide : " . $validateur->errors()->first(),
                        ]);
                    }

                    $donneesValides = [
                        'id_utilisateur' => auth()->id(),
                        ...$validateur->validated(),
                    ];

                    if (! empty($donneesValides['email'])) {
                        Client::updateOrCreate(
                            ['email' => $donneesValides['email'], 'id_utilisateur' => auth()->id()],
                            $donneesValides
                        );
                    } else {
                        Client::create($donneesValides);
                    }
                }
            });
        } finally {
            fclose($handle);
        }

        return back()->with('success', 'Clients importés avec succès !');
    }

    /** Règles alignées sur les longueurs SQL de la table clients. */
    private function reglesClient(): array
    {
        return [
            'nom'            => 'required_without:raison_sociale|nullable|string|max:255',
            'prenom'         => 'nullable|string|max:255',
            'raison_sociale' => 'nullable|string|max:255',
            'adresse'        => 'nullable|string|max:1000',
            'code_postal'    => 'nullable|string|max:10',
            'ville'          => 'nullable|string|max:255',
            'siret'          => 'nullable|string|max:20',
            'email'          => 'nullable|email|max:255',
            'telephone'      => 'nullable|string|max:20',
        ];
    }
}
