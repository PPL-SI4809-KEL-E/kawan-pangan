<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\Kontak;
use App\Models\Wilayah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class KontakPublikController extends Controller
{
    /** Nama parameter pencarian bertingkat, urut dari level 1 (PSKE-151). */
    public const TINGKAT = ['provinsi', 'kabupaten', 'kecamatan', 'desa'];

    public function index(Request $request): View
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            ...array_fill_keys(self::TINGKAT, ['nullable', 'string', 'max:20']),
        ]);

        $jalur = $this->jalurTerpilih($filter);
        $terpilih = $jalur->last();

        $kontak = Kontak::with(['wilayah', 'instansi'])
            ->when($filter['q'] ?? null, function ($query, $q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('nama', 'like', '%'.$q.'%')
                        ->orWhere('jabatan', 'like', '%'.$q.'%')
                        ->orWhereHas('wilayah', fn ($w) => $w->where('nama', 'like', '%'.$q.'%'))
                        ->orWhereHas('instansi', fn ($i) => $i->where('nama', 'like', '%'.$q.'%'));
                });
            })
            ->when($terpilih, fn ($query) => $this->saringWilayah($query, $jalur))
            ->orderBy('nama')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('publik.kontak.index', [
            'kontak' => $kontak,
            'filter' => $filter,
            'terpilih' => $terpilih,
            'tingkat' => $this->pilihanTingkat($jalur),
        ]);
    }

    /**
     * Pilihan dropdown satu tingkat di bawah induk. Tanpa induk berarti daftar provinsi.
     */
    public function opsiWilayah(Request $request): JsonResponse
    {
        $data = $request->validate(['induk' => ['nullable', 'string', 'max:20']]);

        return response()->json(['data' => $this->anakWilayah($data['induk'] ?? null)]);
    }

    /**
     * Ambil wilayah yang dipilih dari provinsi ke bawah. Berhenti di tingkat pertama yang kosong,
     * tidak dikenal, atau bukan bagian dari tingkat di atasnya.
     *
     * @return Collection<int, Wilayah>
     */
    private function jalurTerpilih(array $filter): Collection
    {
        $jalur = collect();

        foreach (self::TINGKAT as $nama) {
            $kode = $filter[$nama] ?? null;
            $wilayah = $kode
                ? Wilayah::query()->whereKey($kode)->where('kode_induk', $jalur->last()?->kode)->first()
                : null;

            if (! $wilayah) {
                break;
            }
            $jalur->push($wilayah);
        }

        return $jalur;
    }

    /**
     * Kontak wilayah terpilih, wilayah di bawahnya, dan wilayah di atasnya. Tingkat atas ikut tampil
     * supaya pengunjung tetap punya nomor yang bisa dihubungi saat desanya belum punya kontak sendiri.
     */
    private function saringWilayah(Builder $query, Collection $jalur): void
    {
        $kode = $jalur->last()->kode;
        $atasan = $jalur->slice(0, -1)->pluck('kode');

        $query->where(fn ($sub) => $sub
            ->where('kode_wilayah', $kode)
            ->orWhere('kode_wilayah', 'like', $kode.'.%')
            ->when($atasan->isNotEmpty(), fn ($s) => $s->orWhereIn('kode_wilayah', $atasan->all())));

        // Urutan: wilayah terpilih, wilayah di bawahnya, lalu tingkat atas dari yang terdekat.
        $query->orderByRaw(
            'case when kode_wilayah = ? then 0 when kode_wilayah like ? then 1 else 2 end',
            [$kode, $kode.'.%'],
        );
        foreach ($atasan->reverse() as $kodeAtasan) {
            $query->orderByRaw('case when kode_wilayah = ? then 0 else 1 end', [$kodeAtasan]);
        }
    }

    /**
     * Isi keempat dropdown sesuai jalur terpilih, sehingga pencarian tetap jalan tanpa JavaScript.
     *
     * @return array<int, array{nama: string, label: string, nilai: ?string, opsi: Collection}>
     */
    private function pilihanTingkat(Collection $jalur): array
    {
        return collect(self::TINGKAT)->map(fn (string $nama, int $i) => [
            'nama' => $nama,
            'label' => Wilayah::LEVEL[$i + 1],
            'nilai' => $jalur->get($i)?->kode,
            'opsi' => $i === 0 || $jalur->has($i - 1)
                ? $this->anakWilayah($jalur->get($i - 1)?->kode)
                : collect(),
        ])->all();
    }

    private function anakWilayah(?string $induk): Collection
    {
        return Wilayah::query()->where('kode_induk', $induk)->orderBy('nama')->toBase()->get(['kode', 'nama']);
    }
}
