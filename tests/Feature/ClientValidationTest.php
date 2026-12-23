<?php

use App\Models\Client;
use App\Models\User;
use Illuminate\Http\UploadedFile;

it('rejette proprement les champs clients hors format au lieu de planter en erreur 500', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('clients.store'), [
            'nom' => 'Dupont',
            'prenom' => ['injection-tableau'],
            'code_postal' => '123456789012345',
            'siret' => str_repeat('1', 25),
        ])
        ->assertSessionHasErrors(['prenom', 'code_postal', 'siret']);

    expect(Client::count())->toBe(0);
});

it('annule tout l’import CSV client si une ligne contient un email invalide', function () {
    $user = User::factory()->create();
    $csv = implode("\n", [
        'nom;prenom;raison_sociale;email;telephone;adresse;code_postal;ville;siret',
        'Martin;Claire;;claire@example.com;0601020304;1 rue A;69001;Lyon;',
        'Durand;Paul;;pas-un-email;0601020305;2 rue B;69002;Lyon;',
    ]);

    $this->actingAs($user)
        ->post(route('clients.import'), [
            'csv_file' => UploadedFile::fake()->createWithContent('clients.csv', $csv),
        ])
        ->assertSessionHasErrors('csv_file');

    expect(Client::count())->toBe(0);
});
