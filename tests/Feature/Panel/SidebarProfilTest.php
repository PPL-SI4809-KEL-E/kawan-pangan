<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarProfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_pengguna_di_sidebar_memiliki_atribut_title_lengkap(): void
    {
        $admin = User::factory()->create([
            'name' => 'Superadmin Uji',
            'email' => 'pengelola.panjang.sekali@kawanpangan.go.id',
            'role' => Role::Superadmin,
            'status' => StatusAkun::Aktif,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('<span title="pengelola.panjang.sekali@kawanpangan.go.id">pengelola.panjang.sekali@kawanpangan.go.id</span>', false);
    }
}
