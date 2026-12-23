<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $document->type_document }} {{ $document->numero }}</title>
    @php
        $template = $document->design_template ?? 'classic';
        $emetteur = $document->user ?? auth()->user();
        $nomClient = $document->client->raison_sociale
            ?: trim($document->client->nom . ' ' . $document->client->prenom);
        $totalLignesHt = (float) $document->lignes->sum('montant_ht');
        $remise = (float) $document->remise_globale;

        // Lecture locale du logo en base64 : fonctionne sous DomPDF sans requête HTTP.
        $logoDataUri = null;
        if ($document->logo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($document->logo_path)) {
            $binaire = \Illuminate\Support\Facades\Storage::disk('public')->get($document->logo_path);
            $ext = strtolower(pathinfo($document->logo_path, PATHINFO_EXTENSION) ?: 'png');
            $mime = $ext === 'jpg' ? 'image/jpeg' : 'image/' . $ext;
            // Sans l'extension GD, DomPDF ne sait lire que le JPEG : mieux vaut un PDF sans logo qu'une erreur 500.
            if ($mime === 'image/jpeg' || extension_loaded('gd')) {
                $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode($binaire);
            }
        }

        $couleurs = [
            'classic' => ['accent' => '#2563eb', 'entete_bg' => '#eff6ff', 'entete_txt' => '#1d4ed8'],
            'minimal' => ['accent' => '#111827', 'entete_bg' => '#111827', 'entete_txt' => '#ffffff'],
            'bold'    => ['accent' => '#ca8a04', 'entete_bg' => '#111827', 'entete_txt' => '#facc15'],
            'modern'  => ['accent' => '#312e81', 'entete_bg' => '#eef2ff', 'entete_txt' => '#312e81'],
        ];
        $theme = $couleurs[$template] ?? $couleurs['classic'];
    @endphp
    <style>
        @page { margin: 28px 32px; }
        body {
            font-family: {{ $template === 'classic' ? 'DejaVu Serif, serif' : 'DejaVu Sans, sans-serif' }};
            font-size: 12px;
            color: #1f2937;
            margin: 0;
            padding: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .bandeau-minimal { border-top: 10px solid #111827; padding-top: 16px; }
        .titre-doc { font-size: 28px; font-weight: bold; color: {{ $theme['accent'] }}; margin: 0; }
        .gris { color: #6b7280; font-size: 11px; }
        .bloc-client {
            border-left: 4px solid {{ $theme['accent'] }};
            padding-left: 12px;
            margin: 20px 0 24px 0;
        }
        .lignes th {
            background-color: {{ $theme['entete_bg'] }};
            color: {{ $theme['entete_txt'] }};
            text-transform: uppercase;
            font-size: 10px;
            padding: 8px;
            text-align: right;
        }
        .lignes th.gauche, .lignes td.gauche { text-align: left; }
        .lignes td {
            padding: 8px;
            border-bottom: 1px solid #e5e7eb;
            text-align: right;
        }
        .totaux { width: 260px; margin-left: auto; margin-top: 16px; }
        .totaux td { padding: 4px 0; }
        .totaux .ttc td {
            border-top: 1px solid #d1d5db;
            padding-top: 8px;
            font-size: 15px;
            font-weight: bold;
            color: {{ $theme['accent'] }};
        }
        .colonne-modern {
            background-color: #312e81;
            color: #ffffff;
            width: 32%;
            vertical-align: top;
            padding: 20px;
        }
        .contenu-modern { width: 68%; vertical-align: top; padding-left: 20px; }
        .pied {
            margin-top: 32px;
            padding-top: 10px;
            border-top: 1px solid #e5e7eb;
            text-align: center;
            font-size: 10px;
            color: #6b7280;
        }
    </style>
</head>
<body>
<div class="{{ $template === 'minimal' ? 'bandeau-minimal' : '' }}">
    @if($template === 'modern')
        <table>
            <tr>
                <td class="colonne-modern">
                    @if($logoDataUri)
                        <img src="{{ $logoDataUri }}" alt="Logo" style="max-width: 110px; max-height: 70px; background: #fff; padding: 6px; border-radius: 4px; margin-bottom: 18px;">
                    @endif
                    <p style="font-size: 10px; text-transform: uppercase; opacity: 0.7; margin-bottom: 4px;">Émetteur</p>
                    <p style="font-weight: bold; font-size: 14px; margin: 0 0 4px 0;">{{ $emetteur?->raison_sociale ?? $emetteur?->name }}</p>
                    @if($emetteur?->adresse)<p style="margin: 2px 0;">{{ $emetteur->adresse }}</p>@endif
                    @if($emetteur?->code_postal || $emetteur?->ville)<p style="margin: 2px 0;">{{ $emetteur->code_postal }} {{ $emetteur->ville }}</p>@endif
                    @if($emetteur?->email)<p style="margin: 2px 0;">{{ $emetteur->email }}</p>@endif
                    @if($emetteur?->telephone)<p style="margin: 2px 0;">{{ $emetteur->telephone }}</p>@endif
                    @if($emetteur?->siret)<p style="margin: 6px 0 0 0; font-size: 10px;">SIRET : {{ $emetteur->siret }}</p>@endif

                    <p style="font-size: 10px; text-transform: uppercase; opacity: 0.7; margin: 24px 0 4px 0;">Destinataire</p>
                    <p style="font-weight: bold; font-size: 14px; margin: 0 0 4px 0;">{{ $nomClient }}</p>
                    @if($document->client->adresse)<p style="margin: 2px 0;">{{ $document->client->adresse }}</p>@endif
                    @if($document->client->code_postal || $document->client->ville)
                        <p style="margin: 2px 0;">{{ $document->client->code_postal }} {{ $document->client->ville }}</p>
                    @endif
                </td>
                <td class="contenu-modern">
                    <div style="text-align: right; margin-bottom: 24px;">
                        <p class="titre-doc">{{ strtoupper($document->type_document) }}</p>
                        <p style="font-weight: bold; margin: 4px 0;">{{ $document->numero }}</p>
                        <p class="gris" style="margin: 2px 0;">Date : {{ \Carbon\Carbon::parse($document->date_emission)->format('d/m/Y') }}</p>
                        @if($document->date_echeance)
                            <p class="gris" style="margin: 2px 0;">Échéance : {{ \Carbon\Carbon::parse($document->date_echeance)->format('d/m/Y') }}</p>
                        @endif
                    </div>
    @else
        <table style="margin-bottom: 20px;">
            <tr>
                <td style="vertical-align: top; width: 55%;">
                    @if($logoDataUri)
                        <img src="{{ $logoDataUri }}" alt="Logo" style="max-height: 65px; max-width: 150px; margin-bottom: 8px;">
                    @endif
                    <p style="font-weight: bold; font-size: 14px; margin: 0 0 4px 0;">{{ $emetteur?->raison_sociale ?? $emetteur?->name }}</p>
                    @if($emetteur?->adresse)<p class="gris" style="margin: 2px 0;">{{ $emetteur->adresse }}</p>@endif
                    @if($emetteur?->code_postal || $emetteur?->ville)<p class="gris" style="margin: 2px 0;">{{ $emetteur->code_postal }} {{ $emetteur->ville }}</p>@endif
                    @if($emetteur?->email)<p class="gris" style="margin: 2px 0;">{{ $emetteur->email }}</p>@endif
                    @if($emetteur?->telephone)<p class="gris" style="margin: 2px 0;">{{ $emetteur->telephone }}</p>@endif
                    @if($emetteur?->siret)<p class="gris" style="margin: 2px 0;">SIRET : {{ $emetteur->siret }}</p>@endif
                </td>
                <td style="vertical-align: top; text-align: right; width: 45%;">
                    <p class="titre-doc">{{ strtoupper($document->type_document) }}</p>
                    <p style="font-size: 14px; font-weight: bold; margin: 4px 0;">{{ $document->numero }}</p>
                    <p class="gris" style="margin: 2px 0;">Date : {{ \Carbon\Carbon::parse($document->date_emission)->format('d/m/Y') }}</p>
                    @if($document->date_echeance)
                        <p class="gris" style="margin: 2px 0;">Échéance : {{ \Carbon\Carbon::parse($document->date_echeance)->format('d/m/Y') }}</p>
                    @endif
                </td>
            </tr>
        </table>

        <div class="bloc-client">
            <p class="gris" style="text-transform: uppercase; font-weight: bold; margin: 0 0 4px 0;">Facturé à</p>
            <p style="font-size: 15px; font-weight: bold; margin: 0 0 4px 0;">{{ $nomClient }}</p>
            @if($document->client->adresse)<p class="gris" style="margin: 2px 0;">{{ $document->client->adresse }}</p>@endif
            @if($document->client->code_postal || $document->client->ville)
                <p class="gris" style="margin: 2px 0;">{{ $document->client->code_postal }} {{ $document->client->ville }}</p>
            @endif
        </div>
    @endif

    <table class="lignes">
        <thead>
        <tr>
            <th class="gauche">Description</th>
            <th>Qté</th>
            <th>Prix Unitaire</th>
            <th>Remise</th>
            <th>TVA</th>
            <th>Total HT</th>
        </tr>
        </thead>
        <tbody>
        @foreach($document->lignes as $ligne)
            <tr>
                <td class="gauche">{{ $ligne->description }}</td>
                <td>{{ $ligne->quantite }}</td>
                <td>{{ number_format($ligne->prix_unitaire, 2, ',', ' ') }} €</td>
                <td>{{ $ligne->remise_percent > 0 ? '-' . $ligne->remise_percent . '%' : '-' }}</td>
                <td>{{ $ligne->taux_tva }}%</td>
                <td style="font-weight: bold;">{{ number_format($ligne->montant_ht, 2, ',', ' ') }} €</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totaux">
        @if($remise > 0)
            <tr>
                <td class="gris">Total HT des lignes</td>
                <td style="text-align: right;">{{ number_format($totalLignesHt, 2, ',', ' ') }} €</td>
            </tr>
            <tr>
                <td style="color: #dc2626;">Remise globale ({{ rtrim(rtrim(number_format($remise, 2, ',', ''), '0'), ',') }} %)</td>
                <td style="text-align: right; color: #dc2626;">- {{ number_format($totalLignesHt - (float) $document->total_ht, 2, ',', ' ') }} €</td>
            </tr>
        @endif
        <tr>
            <td class="gris">Total HT</td>
            <td style="text-align: right;">{{ number_format($document->total_ht, 2, ',', ' ') }} €</td>
        </tr>
        <tr>
            <td class="gris">Total TVA</td>
            <td style="text-align: right;">{{ number_format($document->total_tva, 2, ',', ' ') }} €</td>
        </tr>
        <tr class="ttc">
            <td>Total TTC</td>
            <td style="text-align: right;">{{ number_format($document->total_ttc, 2, ',', ' ') }} €</td>
        </tr>
    </table>

    <div class="pied">
        <p style="font-weight: bold; margin: 0 0 4px 0;">Conditions de règlement</p>
        <p style="margin: 0;">{{ $document->notes ?: 'Paiement à réception de facture.' }}</p>
        @if($emetteur?->mentions_legales)
            <p style="margin: 6px 0 0 0;">{{ $emetteur->mentions_legales }}</p>
        @endif
    </div>

    @if($template === 'modern')
                </td>
            </tr>
        </table>
    @endif
</div>
</body>
</html>
