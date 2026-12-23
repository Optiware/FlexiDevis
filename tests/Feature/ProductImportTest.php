<?php

use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;

it('n’écrase ni les produits sans référence ni la description et la TVA existantes lors d’un import CSV', function () {
    $user = User::factory()->create();

    $existant = Product::create([
        'id_utilisateur' => $user->getKey(),
        'reference' => 'REF-01',
        'designation' => 'Carrelage grès',
        'description' => 'Boîte de 1,44 m²',
        'prix_ht' => 40,
        'tva' => 10,
        'stock_actuel' => 5,
        'seuil_alerte' => 3,
    ]);

    $csv = implode("\n", [
        'reference;designation;prix_ht;stock_actuel;seuil_alerte',
        'REF-01;Carrelage grès;45,50;20;3',
        ';Forfait pose;35;1;',
        ';Forfait déplacement;25;1;',
    ]);

    $this->actingAs($user)
        ->post(route('products.import'), [
            'csv_file' => UploadedFile::fake()->createWithContent('produits.csv', $csv),
        ])
        ->assertSessionHasNoErrors();

    expect(Product::count())->toBe(3);

    $existant->refresh();
    expect((float) $existant->prix_ht)->toBe(45.5)
        ->and($existant->stock_actuel)->toBe(20)
        ->and($existant->description)->toBe('Boîte de 1,44 m²')
        ->and((float) $existant->tva)->toBe(10.0);
});

it('met à jour un produit même si tva et seuil_alerte sont vides', function () {
    $user = User::factory()->create();
    $produit = Product::create([
        'id_utilisateur' => $user->getKey(),
        'designation' => 'Peinture mate',
        'prix_ht' => 30,
        'tva' => 5.5,
        'stock_actuel' => 12,
        'seuil_alerte' => 4,
    ]);

    $this->actingAs($user)
        ->put(route('products.update', $produit->id_produit), [
            'designation' => 'Peinture satinée',
            'prix_ht' => 32,
            'stock_actuel' => 10,
            'tva' => '',
            'seuil_alerte' => '',
        ])
        ->assertRedirect(route('products.index'));

    $produit->refresh();
    expect((float) $produit->tva)->toBe(5.5)
        ->and($produit->seuil_alerte)->toBe(4);
});
