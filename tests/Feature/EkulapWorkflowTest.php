<?php

namespace Tests\Feature;

use App\Ai\Agents\EkulapAnalystAgent;
use App\Enums\DeliveryStatus;
use App\Enums\RecordStatus;
use App\Enums\TransportStatus;
use App\Enums\UserRole;
use App\Models\Block;
use App\Models\DeliveryOrder;
use App\Models\Division;
use App\Models\PksMill;
use App\Models\TphHarvestRecord;
use App\Models\TphPoint;
use App\Models\Truck;
use App\Models\User;
use App\Models\Worker;
use Database\Seeders\EkulapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EkulapWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EkulapSeeder::class);
    }

    public function test_users_can_login_with_nik_only_while_email_name_and_inactive_are_blocked(): void
    {
        $response = $this->post(route('login.store'), [
            'email' => '10010001',
            'password' => 'password',
        ]);
        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $this->post(route('logout'));
        $this->assertGuest();

        // Login menggunakan email atau nama ditolak (harus NIK)
        $this->post(route('login.store'), [
            'email' => 'erik.harahap@ekulap.sinarmas.co.id',
            'password' => 'password',
        ]);
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'Erik Harahap',
            'password' => 'password',
        ]);
        $this->assertGuest();

        // Kerani Produksi diarahkan ke Timbang TPH setelah login
        $keraniLogin = $this->post(route('login.store'), [
            'email' => '10010003',
            'password' => 'password',
        ]);
        $this->assertAuthenticated();
        $keraniLogin->assertRedirect(route('tph-harvest.index'));

        $this->post(route('logout'));

        // Akun Nonaktif diblokir
        $inactiveLogin = $this->post(route('login.store'), [
            'email' => '10010007',
            'password' => 'password',
        ]);
        $this->assertGuest();
        $inactiveLogin->assertSessionHasErrors('email');
    }

    public function test_full_10_sack_350kg_simulation_multi_worker_photos_spb_and_status_kutip_lapis(): void
    {
        Storage::fake('public');

        $kerani = User::query()->where('username', '10010003')->firstOrFail();
        $asisten = User::query()->where('username', '10010004')->firstOrFail();
        $checker = User::query()->where('username', '10010006')->firstOrFail();

        $division = Division::query()->where('code', 'DIV-IV')->firstOrFail();
        $block = Block::query()->where('code', 'A12')->firstOrFail();
        $tph = TphPoint::query()->where('code', 'TPH-A12-01')->firstOrFail();
        $worker1 = Worker::query()->where('worker_code', 'PMN-014')->firstOrFail();
        $worker2 = Worker::query()->where('worker_code', 'PMN-016')->firstOrFail();
        $truck = Truck::query()->where('plate_number', 'BK 8821 XX')->firstOrFail();
        $pks = PksMill::query()->where('code', 'PKS-SM')->firstOrFail();

        // Validasi gambar minimal 3 ditolak jika hanya 2 foto
        $this->actingAs($kerani)->post(route('tph-harvest.store'), [
            'work_date' => now()->toDateString(),
            'block_id' => $block->id,
            'tph_point_id' => $tph->id,
            'worker_ids' => [$worker1->id, $worker2->id],
            'weigher_user_id' => $kerani->id,
            'harvest_type' => 'Kutip Lapis',
            'sack_count' => 10,
            'tph_count' => 2,
            'gross_weight_kg' => 350,
            'photos' => [
                UploadedFile::fake()->image('foto1.jpg'),
                UploadedFile::fake()->image('foto2.jpg'),
            ],
        ])->assertSessionHasErrors('photos');

        // Tahap 1: Kerani timbang 10 karung / 350 Kg (tanpa potongan karung), 2 pekerja, petugas timbang, 3 foto
        $this->actingAs($kerani)->post(route('tph-harvest.store'), [
            'work_date' => now()->toDateString(),
            'block_id' => $block->id,
            'tph_point_id' => $tph->id,
            'worker_ids' => [$worker1->id, $worker2->id],
            'weigher_user_id' => $kerani->id,
            'harvest_type' => 'Kutip Lapis',
            'sack_count' => 10,
            'tph_count' => 2,
            'gross_weight_kg' => 350,
            'input_latitude' => $tph->latitude,
            'input_longitude' => $tph->longitude,
            'photos' => [
                UploadedFile::fake()->image('bukti1.jpg'),
                UploadedFile::fake()->image('bukti2.jpg'),
                UploadedFile::fake()->image('bukti3.jpg'),
            ],
        ])->assertRedirect(route('tph-harvest.index'));

        /** @var TphHarvestRecord $lot */
        $lot = TphHarvestRecord::query()->with('workers')->latest('id')->firstOrFail();
        $this->assertSame(10, $lot->sack_count);
        $this->assertSame(2, $lot->tph_count);
        $this->assertEquals(350.0, $lot->net_weight_kg);
        $this->assertEquals(0.0, $lot->sack_deduction_kg);
        $this->assertSame($kerani->id, $lot->weigher_user_id);
        $this->assertCount(2, $lot->workers);
        $this->assertCount(3, $lot->photo_paths ?? []);
        $this->assertSame(0, $lot->loaded_sack_count);
        $this->assertSame(TransportStatus::BelumDiangkut, $lot->transport_status);
        $this->assertEquals(0.0, $lot->gps_distance_meters);

        // Tahap 2: Muat sebagian (6 dari 10 karung) dengan status Sudah Dikirim + keterangan + 2 foto SPB
        $this->actingAs($asisten)->post(route('surat-jalan.store'), [
            'division_id' => $division->id,
            'truck_id' => $truck->id,
            'pks_mill_id' => $pks->id,
            'notes' => 'Pengangkutan menuju SPB PKS Sei Mangkei',
            'delivery_status' => DeliveryStatus::SudahDikirim->value,
            'loading_photos' => [
                UploadedFile::fake()->image('muat1.jpg'),
                UploadedFile::fake()->image('muat2.jpg'),
            ],
            'items' => [
                ['tph_harvest_record_id' => $lot->id, 'loaded_sacks' => 6],
            ],
        ])->assertRedirect();

        $lot->refresh();
        $this->assertSame(6, $lot->loaded_sack_count);
        $this->assertSame(TransportStatus::DiangkutSebagian, $lot->transport_status);

        /** @var DeliveryOrder $spb1 */
        $spb1 = DeliveryOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(6, $spb1->total_sacks_loaded);
        $this->assertEquals(210.0, $spb1->total_estimated_kg);
        $this->assertSame('Pengangkutan menuju SPB PKS Sei Mangkei', $spb1->notes);
        $this->assertCount(2, $spb1->loading_photo_paths ?? []);
        $this->assertSame(DeliveryStatus::SudahDikirim, $spb1->delivery_status);

        // Tahap 3a: Uji anti-klaim ganda (mencoba muat 5 karung padahal sisa 4)
        $this->actingAs($asisten)->post(route('surat-jalan.store'), [
            'division_id' => $division->id,
            'truck_id' => $truck->id,
            'pks_mill_id' => $pks->id,
            'delivery_status' => DeliveryStatus::BelumMuat->value,
            'items' => [
                ['tph_harvest_record_id' => $lot->id, 'loaded_sacks' => 5],
            ],
        ])->assertSessionHasErrors('items');

        // Tahap 3b: Buat SPB kedua dengan status Belum Muat, lalu kirim dengan 1 foto pengangkutan
        $this->actingAs($kerani)->post(route('surat-jalan.store'), [
            'division_id' => $division->id,
            'truck_id' => $truck->id,
            'pks_mill_id' => $pks->id,
            'notes' => 'Sisa muatan ke SPB sesi sore',
            'delivery_status' => DeliveryStatus::BelumMuat->value,
            'items' => [
                ['tph_harvest_record_id' => $lot->id, 'loaded_sacks' => 4],
            ],
        ])->assertRedirect();

        $lot->refresh();
        $this->assertSame(10, $lot->loaded_sack_count);
        $this->assertSame(TransportStatus::SudahDiangkut, $lot->transport_status);

        /** @var DeliveryOrder $spb2 */
        $spb2 = DeliveryOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(DeliveryStatus::BelumMuat, $spb2->delivery_status);
        $this->assertEquals(140.0, $spb2->total_estimated_kg);

        $this->actingAs($kerani)->post(route('surat-jalan.dispatch', $spb2), [
            'loading_photos' => [
                UploadedFile::fake()->image('kirim1.jpg'),
            ],
        ])->assertRedirect();

        $spb2->refresh();
        $this->assertSame(DeliveryStatus::SudahDikirim, $spb2->delivery_status);
        $this->assertCount(1, $spb2->loading_photo_paths ?? []);

        // Tahap 4: Checker PKS mencatat tiket jembatan timbang PKS
        $this->actingAs($checker)->post(route('pks-reconciliation.weigh', $spb1), [
            'pks_ticket_number' => 'TKT-SM-9001',
            'pks_net_weight_kg' => 206.5,
        ])->assertRedirect(route('pks-reconciliation.index'));

        $spb1->refresh();
        $this->assertEquals(3.5, $spb1->weight_shrinkage_kg);

        $lot->refresh();
        $this->assertSame(TransportStatus::SudahDiangkut, $lot->transport_status);

        $this->actingAs($checker)->post(route('pks-reconciliation.weigh', $spb2), [
            'pks_ticket_number' => 'TKT-SM-9002',
            'pks_net_weight_kg' => 138.0,
        ])->assertRedirect(route('pks-reconciliation.index'));

        $lot->refresh();
        $this->assertSame(TransportStatus::SudahMasukPks, $lot->transport_status);
    }

    public function test_role_permissions_for_kerani_and_asisten_and_ui_props(): void
    {
        $kerani = User::query()->where('username', '10010003')->firstOrFail();
        $asisten = User::query()->where('username', '10010004')->firstOrFail();
        $admin = User::query()->where('username', '10010001')->firstOrFail();

        // Poin #10: Kerani hanya Timbang TPH, SPB, Status Kutip Lapis
        $this->actingAs($kerani)->get(route('home'))->assertRedirect(route('tph-harvest.index'));
        $this->actingAs($kerani)->get(route('tph-harvest.index'))->assertOk();
        $this->actingAs($kerani)->get(route('surat-jalan.index'))->assertOk();
        $this->actingAs($kerani)->get(route('pks-reconciliation.index'))->assertOk();

        $this->actingAs($kerani)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($kerani)->get(route('ai-assistant.index'))->assertForbidden();
        $this->actingAs($kerani)->get(route('master-data.index'))->assertForbidden();
        $this->actingAs($kerani)->get(route('users.index'))->assertForbidden();

        // Poin #11: Supervisi/Asisten tidak bisa atur maupun buka halaman pengguna
        $this->actingAs($asisten)->get(route('dashboard'))->assertOk();
        $this->actingAs($asisten)->get(route('master-data.index'))->assertOk();
        $this->actingAs($asisten)->get(route('users.index'))->assertForbidden();
        $this->actingAs($asisten)->post(route('users.store'), [
            'name' => 'Unauthorized',
            'username' => '10099999',
            'password' => 'secret123',
            'role' => UserRole::KeraniProduksi->value,
            'status' => RecordStatus::Aktif->value,
        ])->assertForbidden();

        // Verifikasi props Dashboard (#3) dan Timbang TPH (#4) serta Status Kutip Lapis (#9)
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/DashboardOverview')
                ->has('kpis.cumulative_restan_days')
                ->where('statusBreakdown', fn ($items) => collect($items)->pluck('status')->doesntContain('Sudah Masuk PKS'))
            );

        $this->actingAs($admin)->get(route('tph-harvest.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tph-harvest/TphHarvestIndex')
                ->where('transportStatuses', fn ($statuses) => collect($statuses)->doesntContain('Sudah Masuk PKS'))
            );

        $this->actingAs($admin)->get(route('pks-reconciliation.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pks-reconciliation/PksReconciliationIndex')
                ->has('summary.waiting_sacks_to_pks')
                ->has('summary.unsent_days')
                ->has('summary.today_sent_percentage')
            );

        // Admin dapat ekspor CSV
        $export = $this->actingAs($admin)->get(route('pks-reconciliation.export'));
        $export->assertOk();
        $pksCsvContent = $export->streamedContent();
        $this->assertStringContainsString('SPB-20261115-001', $pksCsvContent);
        $this->assertStringContainsString('Nama Pekerja', $pksCsvContent);
        $this->assertStringContainsString('Penimbang', $pksCsvContent);
        $this->assertStringContainsString('Suherman', $pksCsvContent);

        // Laravel AI SDK Agent fake test
        EkulapAnalystAgent::fake([
            'Terdapat 26 karung sisa di TPH (TPH-A12-01 dan TPH-A14-01) dan 1 SPB dengan susut > 2%.',
        ]);

        $aiRes = $this->actingAs($admin)->postJson(route('ai-assistant.ask'), [
            'question' => 'Bagaimana status karung Belum Diangkut saat ini?',
        ]);

        $aiRes->assertOk()
            ->assertJsonPath('mode', 'laravel_ai_sdk');

        EkulapAnalystAgent::assertPrompted('Bagaimana status karung Belum Diangkut saat ini?');
    }

    public function test_local_ai_tool_fallback_master_data_and_user_management_work(): void
    {
        $admin = User::query()->where('username', '10010001')->firstOrFail();

        $localAi = $this->actingAs($admin)->postJson(route('ai-assistant.ask'), [
            'question' => 'Cek karung belum diangkut, susut PKS, deviasi GPS, dan pemanen terbaik',
        ]);

        $localAi->assertOk()
            ->assertJsonPath('mode', 'local_tool_engine');
        $this->assertStringContainsString('HRV-20261116-003', (string) $localAi->json('answer'));
        $this->assertStringContainsString('SPB-20261115-002', (string) $localAi->json('answer'));

        // Uji Master Data (Tabel 2 - 7)
        $this->actingAs($admin)->post(route('master-data.divisions.store'), [
            'code' => 'DIV-V',
            'name' => 'Divisi V Sungai Rumbia',
        ])->assertRedirect();

        $divisionV = Division::query()->where('code', 'DIV-V')->firstOrFail();

        $this->actingAs($admin)->post(route('master-data.blocks.store'), [
            'division_id' => $divisionV->id,
            'code' => 'D01',
            'planting_year' => 2021,
        ])->assertRedirect();

        $blockD01 = $divisionV->blocks()->where('code', 'D01')->firstOrFail();

        $this->actingAs($admin)->post(route('master-data.tph-points.store'), [
            'block_id' => $blockD01->id,
            'code' => 'TPH-D01-01',
            'location_label' => 'Simpang Blok D01',
            'latitude' => 3.14001,
            'longitude' => 99.36001,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('master-data.workers.store'), [
            'division_id' => $divisionV->id,
            'worker_code' => 'PMN-099',
            'name' => 'Ahmad Yani',
            'job_type' => 'Pemanen TBS',
            'status' => 'Aktif',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('master-data.trucks.store'), [
            'plate_number' => 'BK 9999 AA',
            'driver_name' => 'Supriadi Baru',
            'driver_phone' => '081299998888',
            'capacity_kg' => 8500,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('master-data.pks-mills.store'), [
            'code' => 'PKS-LB',
            'name' => 'PKS Lubuk Dalam',
        ])->assertRedirect();

        // Uji Tabel 1 Manajemen Pengguna berbasis NIK
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Siti Aminah',
            'username' => '10010099',
            'phone' => '081277776666',
            'password' => 'password123',
            'role' => UserRole::KeraniProduksi->value,
            'division_id' => $divisionV->id,
            'status' => RecordStatus::Aktif->value,
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '10010099', 'role' => 'Kerani Produksi']);
        $this->assertDatabaseHas('tph_points', ['code' => 'TPH-D01-01']);
    }

    public function test_ngrok_forwarded_https_proxy_headers_work_cleanly(): void
    {
        $headers = [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'ekulap-demo.ngrok-free.app',
            'X-Forwarded-Port' => '443',
        ];

        $this->withHeaders($headers)
            ->get('/')
            ->assertRedirect('https://ekulap-demo.ngrok-free.app/login');

        $loginHtml = $this->withHeaders($headers)
            ->get('/login');
        $loginHtml->assertOk();
        $loginHtml->assertSee('https://ekulap-demo.ngrok-free.app/build/assets/', false);
        $loginHtml->assertDontSee(':5173', false);
        $loginHtml->assertDontSee('[::1]', false);

        $admin = User::query()->where('username', '10010001')->firstOrFail();

        $this->actingAs($admin)
            ->withHeaders($headers)
            ->get('/')
            ->assertOk();
    }

    public function test_cross_block_tph_selection_and_backend_image_compression(): void
    {
        Storage::fake('public');

        $kerani = User::query()->where('username', '10010003')->firstOrFail();
        $blockA14 = Block::query()->where('code', 'A14')->firstOrFail();
        $tphA12 = TphPoint::query()->where('code', 'TPH-A12-01')->firstOrFail();
        $worker = Worker::query()->firstOrFail();

        // Buat gambar besar 2400x1800 untuk menguji kompresi otomatis di backend
        $this->actingAs($kerani)->post(route('tph-harvest.store'), [
            'work_date' => now()->toDateString(),
            'block_id' => $blockA14->id,
            'tph_point_id' => $tphA12->id,
            'worker_ids' => [$worker->id],
            'weigher_user_id' => $kerani->id,
            'harvest_type' => 'Kutip Lapis',
            'sack_count' => 8,
            'tph_count' => 1,
            'gross_weight_kg' => 240,
            'input_latitude' => $tphA12->latitude,
            'input_longitude' => $tphA12->longitude,
            'photos' => [
                UploadedFile::fake()->image('large1.png', 2400, 1800),
                UploadedFile::fake()->image('large2.jpg', 2000, 1500),
                UploadedFile::fake()->image('large3.png', 1800, 1200),
            ],
        ])->assertRedirect(route('tph-harvest.index'));

        /** @var TphHarvestRecord $saved */
        $saved = TphHarvestRecord::query()->latest('id')->firstOrFail();
        $this->assertSame($blockA14->id, $saved->block_id);
        $this->assertSame($tphA12->id, $saved->tph_point_id);
        $this->assertSame($blockA14->division_id, $saved->division_id);
        $this->assertCount(3, $saved->photo_paths ?? []);

        foreach ($saved->photo_paths ?? [] as $photoPath) {
            Storage::disk('public')->assertExists($photoPath);
            $this->assertStringEndsWith('.jpg', $photoPath);
        }
    }

    public function test_pks_restan_ratio_and_rekapan_kutip_lapis_page_and_export(): void
    {
        Storage::fake('public');

        $kerani = User::query()->where('username', '10010003')->firstOrFail();
        $admin = User::query()->where('username', '10010001')->firstOrFail();
        $asisten = User::query()->where('username', '10010004')->firstOrFail();
        $block = Block::query()->firstOrFail();
        $tph = TphPoint::query()->firstOrFail();
        $worker = Worker::query()->firstOrFail();

        $today = now()->toDateString();

        // Tambahkan catatan panen hari ini sebanyak 12 karung (belum dimuat ke SPB)
        $this->actingAs($kerani)->post(route('tph-harvest.store'), [
            'work_date' => $today,
            'block_id' => $block->id,
            'tph_point_id' => $tph->id,
            'worker_ids' => [$worker->id],
            'weigher_user_id' => $kerani->id,
            'harvest_type' => 'Kutip Lapis',
            'sack_count' => 12,
            'tph_count' => 1,
            'gross_weight_kg' => 360,
            'input_latitude' => $tph->latitude,
            'input_longitude' => $tph->longitude,
            'photos' => [
                UploadedFile::fake()->image('p1.jpg'),
                UploadedFile::fake()->image('p2.jpg'),
                UploadedFile::fake()->image('p3.jpg'),
            ],
        ])->assertRedirect();

        $expectedPanenSdHi = (int) TphHarvestRecord::query()
            ->whereDate('work_date', '<=', $today)
            ->sum('sack_count');
        $expectedUnloadedSacks = (int) TphHarvestRecord::query()
            ->whereDate('work_date', '<=', $today)
            ->get()
            ->sum(fn (TphHarvestRecord $r): int => $r->remainingSacks());
        $expectedBelumMuatSacks = (int) DeliveryOrder::query()
            ->where('delivery_status', DeliveryStatus::BelumMuat->value)
            ->sum('total_sacks_loaded');
        $expectedRestanSdHi = $expectedUnloadedSacks + $expectedBelumMuatSacks;

        $this->actingAs($admin)->get(route('pks-reconciliation.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pks-reconciliation/PksReconciliationIndex')
                ->where('summary.today_sent_sacks', $expectedRestanSdHi)
                ->where('summary.today_total_sacks', $expectedPanenSdHi)
            );

        // Kerani tidak memiliki akses Rekapan Kutip Lapis; Asisten & Admin bisa melihat & ekspor
        $this->actingAs($kerani)->get(route('rekapan.index'))->assertForbidden();

        $this->actingAs($asisten)->get(route('rekapan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('rekapan/RekapanIndex')
                ->has('dailyRows.0.workers')
                ->has('dailyRows.0.weighers')
                ->has('totals.days_count')
                ->where('totals.total_sacks', (int) TphHarvestRecord::query()->sum('sack_count'))
                ->where('dailyRows.0.workers', fn ($workers) => collect($workers)->contains($worker->name))
                ->where('dailyRows.0.weighers', fn ($weighers) => collect($weighers)->contains($kerani->name))
            );

        $csvResponse = $this->actingAs($admin)->get(route('rekapan.export'));
        $csvResponse->assertOk();
        $dailyCsv = $csvResponse->streamedContent();
        $this->assertStringContainsString($today, $dailyCsv);
        $this->assertStringContainsString('Nama Pekerja', $dailyCsv);
        $this->assertStringContainsString('Penimbang', $dailyCsv);
        $this->assertStringContainsString('Jumlah Stasiun', $dailyCsv);
        $this->assertStringNotContainsString('Jumlah Lot', $dailyCsv);
        $this->assertStringContainsString($worker->name, $dailyCsv);
        $this->assertStringContainsString($kerani->name, $dailyCsv);
    }

    public function test_station_restan_recap_and_restan_age_calculations_handle_future_dates_and_spb_belum_muat(): void
    {
        Storage::fake('public');

        $admin = User::query()->where('username', '10010001')->firstOrFail();
        $kerani = User::query()->where('username', '10010003')->firstOrFail();
        $block = Block::query()->firstOrFail();
        $tph = TphPoint::query()->firstOrFail();
        $worker = Worker::query()->firstOrFail();

        // Tanggal mendatang tidak boleh menghasilkan umur restan positif
        $this->actingAs($kerani)->post(route('tph-harvest.store'), [
            'work_date' => now()->addDays(2)->toDateString(),
            'block_id' => $block->id,
            'tph_point_id' => $tph->id,
            'worker_ids' => [$worker->id],
            'weigher_user_id' => $kerani->id,
            'harvest_type' => 'Kutip Lapis',
            'sack_count' => 7,
            'tph_count' => 1,
            'gross_weight_kg' => 210,
            'input_latitude' => $tph->latitude,
            'input_longitude' => $tph->longitude,
            'photos' => [
                UploadedFile::fake()->image('f1.jpg'),
                UploadedFile::fake()->image('f2.jpg'),
                UploadedFile::fake()->image('f3.jpg'),
            ],
        ])->assertRedirect();

        $futureLot = TphHarvestRecord::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)->get(route('rekapan.index', ['tab' => 'station']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('rekapan/RekapanIndex')
                ->where('filters.tab', 'station')
                ->has('stationRows.0.worker_names')
                ->has('stationRows.0.weigher_names')
                ->has('totals.max_restan_days')
                ->where('stationRows', function ($rows) use ($futureLot, $kerani): bool {
                    foreach ($rows as $row) {
                        foreach ($row['records'] as $lot) {
                            if ($lot['id'] === $futureLot->id) {
                                return $lot['restan_days'] === 0
                                    && ($lot['weigher_name'] ?? null) === $kerani->name;
                            }
                        }
                    }

                    return false;
                })
            );

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/DashboardOverview')
                ->has('kpis.max_restan_days')
                ->has('kpis.pending_station_count')
            );

        $stationCsv = $this->actingAs($admin)->get(route('rekapan.export', ['tab' => 'station']));
        $stationCsv->assertOk();
        $stationCsvContent = $stationCsv->streamedContent();
        $this->assertStringContainsString('Stasiun TPH', $stationCsvContent);
        $this->assertStringContainsString('Nama Pekerja', $stationCsvContent);
        $this->assertStringContainsString('Penimbang', $stationCsvContent);
        $this->assertStringContainsString('Jumlah Stasiun Restan', $stationCsvContent);
        $this->assertStringNotContainsString('Jumlah Lot Restan', $stationCsvContent);
        $this->assertStringContainsString($tph->code, $stationCsvContent);
        $this->assertStringContainsString($worker->name, $stationCsvContent);
        $this->assertStringContainsString($kerani->name, $stationCsvContent);
    }

    public function test_multi_block_selection_persists_relationship_and_displays_across_modules_and_csv(): void
    {
        Storage::fake('public');

        $admin = User::query()->where('username', '10010001')->firstOrFail();
        $kerani = User::query()->where('username', '10010003')->firstOrFail();
        $blockA12 = Block::query()->where('code', 'A12')->firstOrFail();
        $blockA14 = Block::query()->where('code', 'A14')->firstOrFail();
        $tph = TphPoint::query()->where('code', 'TPH-A12-01')->firstOrFail();
        $worker = Worker::query()->where('worker_code', 'PMN-014')->firstOrFail();
        $workDate = now()->subDay()->toDateString();

        // Validasi gagal jika block_ids kosong
        $this->actingAs($kerani)->post(route('tph-harvest.store'), [
            'work_date' => $workDate,
            'block_ids' => [],
            'tph_point_id' => $tph->id,
            'worker_ids' => [$worker->id],
            'weigher_user_id' => $kerani->id,
            'harvest_type' => 'Kutip Lapis',
            'sack_count' => 9,
            'tph_count' => 2,
            'gross_weight_kg' => 280,
            'photos' => [
                UploadedFile::fake()->image('mb1.jpg'),
                UploadedFile::fake()->image('mb2.jpg'),
                UploadedFile::fake()->image('mb3.jpg'),
            ],
        ])->assertSessionHasErrors('block_ids');

        // Simpan catatan Timbang TPH dengan 2 blok sekaligus (A12 & A14)
        $this->actingAs($kerani)->post(route('tph-harvest.store'), [
            'work_date' => $workDate,
            'block_ids' => [$blockA12->id, $blockA14->id],
            'tph_point_id' => $tph->id,
            'worker_ids' => [$worker->id],
            'weigher_user_id' => $kerani->id,
            'harvest_type' => 'Kutip Lapis',
            'sack_count' => 9,
            'tph_count' => 2,
            'gross_weight_kg' => 280,
            'input_latitude' => $tph->latitude,
            'input_longitude' => $tph->longitude,
            'photos' => [
                UploadedFile::fake()->image('mb1.jpg'),
                UploadedFile::fake()->image('mb2.jpg'),
                UploadedFile::fake()->image('mb3.jpg'),
            ],
        ])->assertRedirect(route('tph-harvest.index'));

        /** @var TphHarvestRecord $saved */
        $saved = TphHarvestRecord::query()->with('blocks')->latest('id')->firstOrFail();
        $this->assertSame($blockA12->id, $saved->block_id);
        $this->assertCount(2, $saved->blocks);
        $this->assertEqualsCanonicalizing(['A12', 'A14'], $saved->resolvedBlockCodesList());

        // Pencarian berdasarkan kode blok kedua (A14) tetap menemukan record
        $this->actingAs($admin)->get(route('tph-harvest.index', ['search' => 'A14']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tph-harvest/TphHarvestIndex')
                ->where('records.data', fn ($rows) => collect($rows)->contains(fn ($r) => $r['id'] === $saved->id))
            );

        // SPB availableLots menampilkan gabungan blok
        $this->actingAs($admin)->get(route('surat-jalan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('surat-jalan/SuratJalanIndex')
                ->where('availableLots', fn ($lots) => collect($lots)->contains(
                    fn ($lot) => $lot['id'] === $saved->id && str_contains((string) $lot['block_code'], 'A12') && str_contains((string) $lot['block_code'], 'A14'),
                ))
            );

        // Rekapan harian & ekspor CSV harian memuat kedua blok
        $dailyCsv = $this->actingAs($admin)
            ->get(route('rekapan.export', ['date_from' => $workDate, 'date_to' => $workDate]))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('A12', $dailyCsv);
        $this->assertStringContainsString('A14', $dailyCsv);

        // Rekapan stasiun & ekspor CSV stasiun memuat kedua blok
        $stationCsv = $this->actingAs($admin)
            ->get(route('rekapan.export', ['tab' => 'station', 'date_from' => $workDate, 'date_to' => $workDate]))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('A12', $stationCsv);
        $this->assertStringContainsString('A14', $stationCsv);
    }

    public function test_rekapan_worker_tab_and_detail_csv_export_without_proration(): void
    {
        $admin = User::query()->where('username', '10010001')->firstOrFail();
        $joko = Worker::query()->where('worker_code', 'PMN-015')->firstOrFail();
        $slamet = Worker::query()->where('worker_code', 'PMN-016')->firstOrFail();

        // Tab Rekap per Pekerja menampilkan workerRows beserta detail catatan tanpa pembagian nilai
        $this->actingAs($admin)
            ->get(route('rekapan.index', ['tab' => 'worker']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('rekapan/RekapanIndex')
                ->where('filters.tab', 'worker')
                ->has('workerRows.0.records')
                ->where('workerRows', function ($rows) use ($joko): bool {
                    $row = collect($rows)->firstWhere('worker_id', $joko->id);
                    if ($row === null) {
                        return false;
                    }

                    $lot2 = collect($row['records'])->firstWhere('lot_number', 'HRV-20261115-002');
                    if ($lot2 === null) {
                        return false;
                    }

                    // HRV-20261115-002 memiliki 2 pekerja (Joko & Slamet), 15 karung, 520 Kg -> tidak dibagi
                    return (int) $lot2['sack_count'] === 15
                        && (float) $lot2['net_weight_kg'] === 520.0
                        && (int) $lot2['team_size'] === 2
                        && str_contains((string) $lot2['team_mates'], 'Slamet Riyadi');
                })
            );

        // Ekspor CSV detail per pekerja menampilkan baris per pekerja & tanggal/stasiun
        $workerCsvResponse = $this->actingAs($admin)
            ->get(route('rekapan.export', ['tab' => 'worker']));
        $workerCsvResponse->assertOk();
        $workerCsv = $workerCsvResponse->streamedContent();

        $this->assertStringContainsString('Kode Pekerja', $workerCsv);
        $this->assertStringContainsString('Nama Pekerja', $workerCsv);
        $this->assertStringContainsString('No. Stasiun', $workerCsv);
        $this->assertStringContainsString('Penimbang', $workerCsv);
        $this->assertStringContainsString('Jumlah Pekerja Tim', $workerCsv);
        $this->assertStringContainsString('Rekan Tim', $workerCsv);
        $this->assertStringContainsString('Berat Netto (Kg)', $workerCsv);
        $this->assertStringContainsString($joko->worker_code, $workerCsv);
        $this->assertStringContainsString($slamet->worker_code, $workerCsv);
        $this->assertStringContainsString('HRV-20261115-002', $workerCsv);

        // Filter CSV khusus 1 pekerja hanya memuat baris milik pekerja tersebut
        $singleWorkerCsv = $this->actingAs($admin)
            ->get(route('rekapan.export', ['tab' => 'worker', 'worker_id' => $joko->id]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString($joko->worker_code, $singleWorkerCsv);
        $this->assertStringNotContainsString('PMN-014', $singleWorkerCsv);
    }
}
