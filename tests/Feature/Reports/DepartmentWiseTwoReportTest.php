<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;

test('department wise two report loads jquery and select2 from files that exist', function () {
    $user = User::factory()->create();
    $user->givePermissionTo([
        Permission::findOrCreate('view reports', 'sanctum'),
        Permission::findOrCreate('view department reports', 'sanctum'),
    ]);

    $response = $this->actingAs($user)->get(route('reports.misc.category-wise-two'));

    $response->assertOk();

    foreach (['js/jquery-3.6.0.min.js', 'js/select2.min.js', 'css/select2.min.css'] as $path) {
        $response->assertSee(asset($path), false);
        expect(public_path($path))->toBeFile();
    }
});
