<?php

namespace Tests\Feature;

use App\Livewire\Admin\Pelanggaran\Analis\PelanggaranAnalisDetail;
use App\Livewire\Admin\Pelanggaran\Analis\PelanggaranAnalisForm;
use App\Models\Pelanggaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PelanggaranDeleteDokumenSanksiTest extends TestCase
{
    use RefreshDatabase;

    private function createPelanggaran(array $overrides = []): Pelanggaran
    {
        return Pelanggaran::create(array_merge([
            'no_pelanggaran' => '150/Wasdal-Taru/XII/2026',
            'tgl_laporan' => '2026-12-01',
            'sumber_informasi_pelanggaran' => 'Hasil Pengawasan dan Monitoring',
            'nama_pemilik_perusahaan' => 'PT Uji Hapus Dokumen',
            'alamat_pelanggaran' => 'Jl. Majapahit No. 99',
            'kel_pelanggaran' => 'Pagesangan',
            'kec_pelanggaran' => 'Mataram',
            'koordinat_pelanggaran' => '-8.590, 116.100',
            'temuan_pelanggaran' => 'Ada Pelanggaran',
            'klasifikasi_pelanggaran' => 'Pelanggaran Tinggi',
            'status' => 'On Progress',
        ], $overrides));
    }

    public function test_delete_dokumen_sanksi_dari_form_menghapus_file_dan_sinkron_tindak_lanjut(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'admin-pelanggaran']);
        $this->actingAs($user);

        $sp1Path = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/SP1_test.pdf';
        $pembongkaranPath = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/PEMBONGKARAN_test.pdf';
        Storage::disk('public')->put($sp1Path, 'dummy sp1');
        Storage::disk('public')->put($pembongkaranPath, 'dummy pembongkaran');

        $pelanggaran = $this->createPelanggaran([
            'file_sp1' => $sp1Path,
            'file_pembongkaran_bangunan' => $pembongkaranPath,
            'tindak_lanjut' => 'Surat Peringatan I, Pembongkaran Bangunan',
        ]);

        $tempReplacement = UploadedFile::fake()->create('sp1_baru.pdf', 50, 'application/pdf');

        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->assertSee('2 / 8 terunggah')
            ->set('upload_sp1', $tempReplacement)
            ->call('removeExistingDokumenSanksi', 'file_sp1')
            ->assertDispatched('toast')
            ->assertSet('upload_sp1', null)
            ->assertSet('tindak_lanjut', 'Pembongkaran Bangunan')
            ->assertSee('1 / 8 terunggah');

        $pelanggaran->refresh();
        $this->assertNull($pelanggaran->file_sp1);
        $this->assertEquals($pembongkaranPath, $pelanggaran->file_pembongkaran_bangunan);
        $this->assertEquals('Pembongkaran Bangunan', $pelanggaran->tindak_lanjut);
        Storage::disk('public')->assertMissing($sp1Path);
        Storage::disk('public')->assertExists($pembongkaranPath);

        // Hapus dokumen terakhir -> tindak_lanjut menjadi 'Menunggu Unggahan Dokumen Sanksi'
        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'file_pembongkaran_bangunan')
            ->assertDispatched('toast')
            ->assertSet('tindak_lanjut', 'Menunggu Unggahan Dokumen Sanksi')
            ->assertSee('0 / 8 terunggah');

        $pelanggaran->refresh();
        $this->assertNull($pelanggaran->file_pembongkaran_bangunan);
        $this->assertEquals('Menunggu Unggahan Dokumen Sanksi', $pelanggaran->tindak_lanjut);
        Storage::disk('public')->assertMissing($pembongkaranPath);
    }

    public function test_delete_dokumen_sanksi_dari_detail_hanya_menampilkan_tombol_hapus_untuk_dokumen_sanksi(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($user);

        $sp1Path = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/SP1_detail.pdf';
        $skPath = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/SK_detail.pdf';
        $pembatalanPath = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/BATAL_detail.pdf';
        $baSurveyPath = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/BA_survey.pdf';
        Storage::disk('public')->put($sp1Path, 'sp1');
        Storage::disk('public')->put($skPath, 'sk');
        Storage::disk('public')->put($pembatalanPath, 'batal');
        Storage::disk('public')->put($baSurveyPath, 'ba survey');

        $pelanggaran = $this->createPelanggaran([
            'file_sp1' => $sp1Path,
            'file_sk_sanksi_pemberhentian' => $skPath,
            'file_pembatalan_kkpr' => $pembatalanPath,
            'file_ba_survey' => $baSurveyPath,
            'tindak_lanjut' => 'Surat Peringatan I, Penghentian Sementara Kegiatan, Pembatalan & Pencabutan KKPR',
        ]);

        Livewire::test(PelanggaranAnalisDetail::class, ['id' => $pelanggaran->id])
            ->assertSee("removeExistingDokumenSanksi('file_sp1')", false)
            ->assertSee("removeExistingDokumenSanksi('file_sk_sanksi_pemberhentian')", false)
            ->assertSee("removeExistingDokumenSanksi('file_pembatalan_kkpr')", false)
            ->assertDontSee("removeExistingDokumenSanksi('file_ba_survey')", false)
            ->call('removeExistingDokumenSanksi', 'file_sp1')
            ->assertDispatched('toast')
            ->assertSet('tindak_lanjut', 'Penghentian Sementara Kegiatan, Pembatalan & Pencabutan KKPR')
            ->call('removeExistingDokumenSanksi', 'file_sk_sanksi_pemberhentian')
            ->assertSet('tindak_lanjut', 'Pembatalan & Pencabutan KKPR')
            ->call('removeExistingDokumenSanksi', 'file_pembatalan_kkpr')
            ->assertSet('tindak_lanjut', 'Menunggu Unggahan Dokumen Sanksi')
            ->assertDontSee('Dokumen Sanksi Administratif Lainnya');

        $pelanggaran->refresh();
        $this->assertNull($pelanggaran->file_sp1);
        $this->assertNull($pelanggaran->file_sk_sanksi_pemberhentian);
        $this->assertNull($pelanggaran->file_pembatalan_kkpr);
        $this->assertEquals($baSurveyPath, $pelanggaran->file_ba_survey);
        Storage::disk('public')->assertMissing($sp1Path);
        Storage::disk('public')->assertMissing($skPath);
        Storage::disk('public')->assertMissing($pembatalanPath);
        Storage::disk('public')->assertExists($baSurveyPath);
    }

    public function test_allowlist_menolak_kolom_dan_properti_bukan_dokumen_sanksi(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'admin-pelanggaran']);
        $this->actingAs($user);

        $kkprPath = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/KKPR_test.pdf';
        $baPath = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/BA_test.pdf';
        Storage::disk('public')->put($kkprPath, 'kkpr');
        Storage::disk('public')->put($baPath, 'ba');

        $pelanggaran = $this->createPelanggaran([
            'file_kkpr_skrk' => $kkprPath,
            'file_ba_survey' => $baPath,
        ]);

        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'no_pelanggaran')
            ->assertStatus(422);

        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'file_kkpr_skrk')
            ->assertStatus(422);

        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->call('removeTempDokumenSanksi', 'upload_kkpr_skrk')
            ->assertStatus(422);

        Livewire::test(PelanggaranAnalisDetail::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'file_ba_survey')
            ->assertStatus(422);

        $pelanggaran->refresh();
        $this->assertEquals('150/Wasdal-Taru/XII/2026', $pelanggaran->no_pelanggaran);
        $this->assertEquals($kkprPath, $pelanggaran->file_kkpr_skrk);
        $this->assertEquals($baPath, $pelanggaran->file_ba_survey);
        Storage::disk('public')->assertExists($kkprPath);
        Storage::disk('public')->assertExists($baPath);
    }

    public function test_role_tidak_berwenang_ditolak_saat_menghapus_dokumen_sanksi(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'surveyor']);
        $this->actingAs($user);

        $sp1Path = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/SP1_auth.pdf';
        Storage::disk('public')->put($sp1Path, 'sp1');

        $pelanggaran = $this->createPelanggaran([
            'file_sp1' => $sp1Path,
            'tindak_lanjut' => 'Surat Peringatan I',
        ]);

        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'file_sp1')
            ->assertStatus(403);

        Livewire::test(PelanggaranAnalisDetail::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'file_sp1')
            ->assertStatus(403);

        $pelanggaran->refresh();
        $this->assertEquals($sp1Path, $pelanggaran->file_sp1);
        Storage::disk('public')->assertExists($sp1Path);
    }

    public function test_hapus_dokumen_saat_file_fisik_sudah_hilang_tetap_membersihkan_db(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'admin-pelanggaran']);
        $this->actingAs($user);

        $pelanggaran = $this->createPelanggaran([
            'file_sp2' => 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/tidak_ada.pdf',
            'tindak_lanjut' => 'Surat Peringatan II',
        ]);

        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'file_sp2')
            ->assertDispatched('toast')
            ->assertSet('tindak_lanjut', 'Menunggu Unggahan Dokumen Sanksi');

        $pelanggaran->refresh();
        $this->assertNull($pelanggaran->file_sp2);
        $this->assertEquals('Menunggu Unggahan Dokumen Sanksi', $pelanggaran->tindak_lanjut);
    }

    public function test_batal_file_sementara_tidak_menghapus_file_tersimpan(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'admin-pelanggaran']);
        $this->actingAs($user);

        $sp1Path = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/SP1_keep.pdf';
        Storage::disk('public')->put($sp1Path, 'sp1 keep');

        $pelanggaran = $this->createPelanggaran([
            'file_sp1' => $sp1Path,
            'tindak_lanjut' => 'Surat Peringatan I',
        ]);

        $tempFile = UploadedFile::fake()->create('draft_sp1.pdf', 50, 'application/pdf');

        Livewire::test(PelanggaranAnalisForm::class, ['id' => $pelanggaran->id])
            ->set('upload_sp1', $tempFile)
            ->call('removeTempDokumenSanksi', 'upload_sp1')
            ->assertSet('upload_sp1', null);

        $pelanggaran->refresh();
        $this->assertEquals($sp1Path, $pelanggaran->file_sp1);
        Storage::disk('public')->assertExists($sp1Path);
    }

    public function test_hapus_dokumen_pada_kasus_tidak_ada_pelanggaran_mempertahankan_tindak_lanjut_null(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'admin-pelanggaran']);
        $this->actingAs($user);

        $sp1Path = 'pelanggaran/150-Wasdal-Taru-XII-2026/dokumen/SP1_legacy.pdf';
        Storage::disk('public')->put($sp1Path, 'sp1 legacy');

        $pelanggaran = $this->createPelanggaran([
            'temuan_pelanggaran' => 'Tidak Ada Pelanggaran',
            'klasifikasi_pelanggaran' => null,
            'file_sp1' => $sp1Path,
            'tindak_lanjut' => null,
        ]);

        Livewire::test(PelanggaranAnalisDetail::class, ['id' => $pelanggaran->id])
            ->call('removeExistingDokumenSanksi', 'file_sp1')
            ->assertSet('tindak_lanjut', null);

        $pelanggaran->refresh();
        $this->assertNull($pelanggaran->file_sp1);
        $this->assertNull($pelanggaran->tindak_lanjut);
        Storage::disk('public')->assertMissing($sp1Path);
    }
}
