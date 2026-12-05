<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\User;

/* T-LIST-02 Row numbers on S-53: the position in the filtered and sorted result, continuing across pages. */

test('page 2 of 25 rows starts at 26 and a new filter numbers from 1 again', function () {
    $this->actingAs(User::factory()->admin([Company::factory()->create()->id])->create());
    foreach (range(1, 28) as $i) {
        Product::factory()->create(['name' => sprintf('Barang %02d', $i), 'kind' => $i <= 3 ? 'service' : 'goods']);
    }

    $this->get('/products?sort=nama&page=2')->assertInertia(fn ($page) => $page
        ->where('products.meta.from', 26)->where('products.meta.to', 28)->where('products.meta.total', 28)
        ->where('products.data.0.name', 'Barang 26')->has('products.data', 3));
    $this->get('/products?kind=service')->assertInertia(fn ($page) => $page
        ->where('products.meta.from', 1)->where('products.meta.total', 3));
    // The number is computed on the page, never sent or stored: rows carry no position.
    $this->get('/products')->assertInertia(fn ($page) => $page->missing('products.data.0.no')->missing('products.data.0.number'));
})->group('T-LIST-02');
