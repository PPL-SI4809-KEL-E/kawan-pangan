@extends('layouts.panel')

@section('title', 'Buat Rencana Pengiriman')

@php
    $detailAwal = old('detail');
    if (! is_array($detailAwal) || $detailAwal === []) {
        $detailAwal = [];
        foreach ($kebutuhanAwal as $komoditasId => $jumlah) {
            $detailAwal[] = [
                'komoditas_id' => $komoditasId,
                'jumlah_dikirim' => \App\Support\AngkaIndonesia::isian($jumlah),
            ];
        }
        if ($detailAwal === []) {
            $detailAwal[] = ['komoditas_id' => '', 'jumlah_dikirim' => ''];
        }
    }

    $gudangRekomendasiId = $rekomendasiAwal['gudang_rekomendasi']['gudang_id'] ?? null;
    $gudangTerpilih = old('gudang_asal_id', $gudangRekomendasiId);
    $laporanTerpilihNilai = old('laporan_id', $laporanTerpilih?->id);

    $petaPetugas = $petugasPerInstansi->map(fn ($daftar) => $daftar->map(fn ($u) => [
        'id' => $u->id,
        'nama' => $u->name,
        'email' => $u->email,
    ])->values())->all();
@endphp

@section('content')
<div class="page-header">
    <div>
        <a class="btn btn-ghost btn-sm btn-back" href="{{ route($prefixRute.'.index') }}">
            <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-left"/></svg>Daftar pengiriman
        </a>
        <h1>Buat rencana pengiriman</h1>
        <p>Susun rencana pengiriman dari laporan terverifikasi dengan bantuan rekomendasi gudang asal.</p>
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-error" role="alert">
        <strong>Periksa kembali isian formulir:</strong>
        <ul>
            @foreach ($errors->all() as $pesan)
                <li>{{ $pesan }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if ($daftarLaporan->isEmpty())
    <div class="sheet"><div class="sheet-section">
        <div class="state">
            <span class="state-icon" aria-hidden="true"><svg class="icon"><use href="#i-file"/></svg></span>
            <div class="state-content">
                <p class="state-title">Belum ada laporan berstatus DIVERIFIKASI</p>
                <p class="state-text">Rencana pengiriman hanya dapat dibuat dari laporan kebutuhan yang sudah diverifikasi.</p>
            </div>
        </div>
    </div></div>
@elseif ($daftarGudang->isEmpty())
    <div class="sheet"><div class="sheet-section">
        <div class="state">
            <span class="state-icon" aria-hidden="true"><svg class="icon"><use href="#i-warehouse"/></svg></span>
            <div class="state-content">
                <p class="state-title">Belum ada gudang aktif yang tersedia</p>
                <p class="state-text">Pastikan instansi Anda memiliki minimal satu gudang aktif sebelum membuat rencana pengiriman.</p>
            </div>
        </div>
    </div></div>
@else
<form class="sheet" method="POST" action="{{ route($prefixRute.'.store') }}" novalidate>
    @csrf

    <div class="sheet-section">
        <div class="field @error('laporan_id') has-error @enderror">
            <label for="laporan_id">Laporan kebutuhan (terverifikasi) <span class="required">*</span></label>
            <select
                class="select"
                id="laporan_id"
                name="laporan_id"
                required
                data-url-rekomendasi="{{ route($prefixRute.'.rekomendasi', ['laporan' => '__LAPORAN__']) }}"
            >
                <option value="">Pilih laporan terverifikasi</option>
                @foreach ($daftarLaporan as $lap)
                    <option value="{{ $lap->id }}" @selected((string) $laporanTerpilihNilai === (string) $lap->id)>
                        {{ $lap->kode_laporan }} — {{ $lap->wilayah?->nama ?? $lap->kode_wilayah }} ({{ $lap->labelUrgensi() }})
                    </option>
                @endforeach
            </select>
            @error('laporan_id')<span class="field-error">{{ $message }}</span>@enderror
        </div>

        <div id="panel-rekomendasi" class="card mt-3" @if (! $rekomendasiAwal) hidden @endif>
            <strong>Rekomendasi gudang asal</strong>
            <p id="rekomendasi-pesan" class="text-muted">
                {{ $rekomendasiAwal['pesan'] ?? '' }}
            </p>
            <div id="rekomendasi-ringkasan">
                @if ($rekomendasiAwal && $rekomendasiAwal['gudang_rekomendasi'])
                    <p>
                        Gudang disarankan:
                        <strong>{{ $rekomendasiAwal['gudang_rekomendasi']['nama_gudang'] }}</strong>
                        <span class="badge badge-info">{{ \App\Services\LayananRekomendasiGudang::LABEL_CAKUPAN[$rekomendasiAwal['gudang_rekomendasi']['status_cakupan']] }}</span>
                    </p>
                @endif
            </div>
        </div>
    </div>

    <div class="sheet-section">
        <h2>Stok gudang</h2>
        <p class="text-muted">Stok tersedia, sudah dikurangi yang dicadangkan untuk pengiriman lain.</p>
        <div class="table-wrap mt-2" tabindex="0" role="region" aria-label="Stok tersedia per gudang">
            <table class="table table-kartu" id="tabel-stok-gudang"><thead></thead><tbody></tbody></table>
        </div>
    </div>

    <div class="sheet-section">
        <div class="grid grid-2">
            <div class="field @error('gudang_asal_id') has-error @enderror">
                <label for="gudang_asal_id">Gudang asal <span class="required">*</span></label>
                <select class="select" id="gudang_asal_id" name="gudang_asal_id" required>
                    <option value="">Pilih gudang asal</option>
                    @foreach ($daftarGudang as $gdg)
                        <option
                            value="{{ $gdg->id }}"
                            data-instansi="{{ $gdg->instansi_id }}"
                            @selected((string) $gudangTerpilih === (string) $gdg->id)
                        >
                            {{ $gdg->nama }}@if ($gdg->instansi) — {{ $gdg->instansi->nama }}@endif
                        </option>
                    @endforeach
                </select>
                @error('gudang_asal_id')<span class="field-error">{{ $message }}</span>@enderror
            </div>

            <div class="field @error('petugas_id') has-error @enderror">
                <label for="petugas_id">Petugas pengantar <span class="required">*</span></label>
                <select class="select" id="petugas_id" name="petugas_id" required data-old-petugas="{{ old('petugas_id') }}">
                    <option value="">Pilih petugas instansi</option>
                    @foreach ($petugasPerInstansi as $instansiId => $daftarPetugas)
                        @foreach ($daftarPetugas as $ptg)
                            <option
                                value="{{ $ptg->id }}"
                                data-instansi="{{ $instansiId }}"
                                @selected((string) old('petugas_id') === (string) $ptg->id)
                            >
                                {{ $ptg->name }} ({{ $ptg->email }})
                            </option>
                        @endforeach
                    @endforeach
                </select>
                @error('petugas_id')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        </div>
    </div>

    <div class="sheet-section">
        <div class="grid grid-2">
            <div class="field @error('jadwal_berangkat') has-error @enderror">
                <label for="jadwal_berangkat">Jadwal berangkat <span class="required">*</span></label>
                <input
                    class="input"
                    id="jadwal_berangkat"
                    name="jadwal_berangkat"
                    type="datetime-local"
                    value="{{ old('jadwal_berangkat') }}"
                    required
                >
                @error('jadwal_berangkat')<span class="field-error">{{ $message }}</span>@enderror
            </div>

            <div class="field @error('estimasi_tiba') has-error @enderror">
                <label for="estimasi_tiba">Estimasi tiba</label>
                <input
                    class="input"
                    id="estimasi_tiba"
                    name="estimasi_tiba"
                    type="datetime-local"
                    value="{{ old('estimasi_tiba') }}"
                >
                <span class="field-help">Opsional; jika diisi, tidak boleh lebih awal dari jadwal berangkat.</span>
                @error('estimasi_tiba')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        </div>
    </div>

    <div class="sheet-section">
        <div class="page-header">
            <div>
                <h2>Rincian komoditas dikirim</h2>
                <p class="text-muted">Tambahkan minimal satu komoditas. Seribu boleh ditulis 1000 atau 1.000, desimal pakai koma.</p>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" id="btn-tambah-item">+ Tambah komoditas</button>
        </div>

        @error('detail')<p class="field-error">{{ $message }}</p>@enderror

        <div id="daftar-detail-item">
            @foreach ($detailAwal as $indeks => $baris)
                <div class="grid grid-2 detail-baris mt-2">
                    <div class="field @error("detail.$indeks.komoditas_id") has-error @enderror">
                        <label>Komoditas <span class="required">*</span></label>
                        <select class="select" name="detail[{{ $indeks }}][komoditas_id]" required>
                            <option value="" data-satuan="">Pilih komoditas</option>
                            @foreach ($daftarKomoditas as $kmd)
                                <option value="{{ $kmd->id }}" data-satuan="{{ $kmd->satuan }}" @selected((string) ($baris['komoditas_id'] ?? '') === (string) $kmd->id)>
                                    {{ $kmd->nama }} ({{ $kmd->satuan }})
                                </option>
                            @endforeach
                        </select>
                        @error("detail.$indeks.komoditas_id")<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="field @error("detail.$indeks.jumlah_dikirim") has-error @enderror">
                        <label>Jumlah dikirim <span class="required">*</span></label>
                        <div class="cluster">
                            <input
                                class="input"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                data-jumlah
                                name="detail[{{ $indeks }}][jumlah_dikirim]"
                                value="{{ $baris['jumlah_dikirim'] ?? '' }}"
                                required
                            >
                            <button type="button" class="btn btn-ghost btn-sm btn-hapus-item">Hapus</button>
                        </div>
                        <span class="field-help info-stok-tersedia" aria-live="polite"></span>
                        @error("detail.$indeks.jumlah_dikirim")<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="sheet-section">
        <div class="page-actions">
            <button class="btn btn-primary" type="submit">Simpan rencana pengiriman</button>
            <a class="btn btn-secondary" href="{{ route($prefixRute.'.index') }}">Batal</a>
        </div>
    </div>
</form>

<template id="template-detail-baris">
    <div class="grid grid-2 detail-baris mt-2">
        <div class="field">
            <label>Komoditas <span class="required">*</span></label>
            <select class="select" name="detail[__INDEX__][komoditas_id]" required>
                <option value="" data-satuan="">Pilih komoditas</option>
                @foreach ($daftarKomoditas as $kmd)
                    <option value="{{ $kmd->id }}" data-satuan="{{ $kmd->satuan }}">{{ $kmd->nama }} ({{ $kmd->satuan }})</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label>Jumlah dikirim <span class="required">*</span></label>
            <div class="cluster">
                <input class="input" type="text" inputmode="decimal" autocomplete="off" data-jumlah name="detail[__INDEX__][jumlah_dikirim]" required>
                <button type="button" class="btn btn-ghost btn-sm btn-hapus-item">Hapus</button>
            </div>
            <span class="field-help info-stok-tersedia" aria-live="polite"></span>
        </div>
    </div>
</template>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const petaPetugas = @json($petaPetugas);
    const petaStokTersedia = @json($stokTersediaPerGudang ?? []);
    const selectLaporan = document.getElementById('laporan_id');
    const selectGudang = document.getElementById('gudang_asal_id');
    const selectPetugas = document.getElementById('petugas_id');
    const panelRekomendasi = document.getElementById('panel-rekomendasi');
    const pesanRekomendasi = document.getElementById('rekomendasi-pesan');
    const ringkasanRekomendasi = document.getElementById('rekomendasi-ringkasan');
    const wadahDetail = document.getElementById('daftar-detail-item');
    const templateBaris = document.getElementById('template-detail-baris');
    const tombolTambah = document.getElementById('btn-tambah-item');
    const tabelStok = document.getElementById('tabel-stok-gudang');
    const daftarKomoditas = @json($daftarKomoditas);
    const daftarGudang = @json($daftarGudang->map(fn ($g) => ['id' => $g->id, 'nama' => $g->nama])->values());
    const formatAngka = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 });

    let indeksBerikutnya = wadahDetail ? wadahDetail.querySelectorAll('.detail-baris').length : 1;

    function perbaruiInfoStokBaris(baris) {
        if (!baris || !selectGudang) return;
        const selectKomoditas = baris.querySelector('select');
        const inputJumlah = baris.querySelector('[data-jumlah]');
        const infoEl = baris.querySelector('.info-stok-tersedia');
        if (!selectKomoditas || !inputJumlah || !infoEl) return;

        const gudangId = selectGudang.value;
        const komoditasId = selectKomoditas.value;
        const opsiKomoditas = selectKomoditas.options[selectKomoditas.selectedIndex];
        const satuan = opsiKomoditas && opsiKomoditas.dataset.satuan ? ` ${opsiKomoditas.dataset.satuan}` : '';

        if (!gudangId || !komoditasId) {
            infoEl.textContent = '';
            infoEl.classList.remove('field-error');
            return;
        }

        const stokGudang = petaStokTersedia[gudangId] || {};
        const stokTersedia = parseFloat(stokGudang[komoditasId] ?? '0');
        const nilaiInput = bacaAngka(inputJumlah.value);
        const teksStok = `${formatAngka.format(stokTersedia)}${satuan}`;

        if (stokTersedia <= 0) {
            infoEl.textContent = 'Stok kosong di gudang ini. Hapus baris ini atau pilih gudang lain.';
            infoEl.classList.add('field-error');
        } else if (!Number.isNaN(nilaiInput) && nilaiInput > stokTersedia) {
            infoEl.textContent = `Melebihi stok tersedia di gudang asal (${teksStok}).`;
            infoEl.classList.add('field-error');
        } else {
            infoEl.textContent = `Stok tersedia di gudang asal: ${teksStok}.`;
            infoEl.classList.remove('field-error');
        }
    }

    function perbaruiInfoStokSemuaBaris() {
        if (!wadahDetail) return;
        wadahDetail.querySelectorAll('.detail-baris').forEach(perbaruiInfoStokBaris);
        perbaruiTabelStok();
    }

    // Stok semua gudang untuk komoditas di formulir; sebelum ada yang dipilih, semua komoditas ditampilkan.
    function perbaruiTabelStok() {
        if (!tabelStok || !wadahDetail) return;
        const perlu = new Map();
        wadahDetail.querySelectorAll('.detail-baris').forEach((baris) => {
            const id = baris.querySelector('select')?.value;
            if (id) perlu.set(Number(id), bacaAngka(baris.querySelector('[data-jumlah]')?.value ?? ''));
        });
        const kolom = perlu.size > 0 ? daftarKomoditas.filter((k) => perlu.has(k.id)) : daftarKomoditas;

        const kepala = document.createElement('tr');
        ['Gudang', ...kolom.map((k) => k.nama)].forEach((teks, i) => {
            const th = document.createElement('th');
            th.scope = 'col';
            if (i > 0) th.className = 'num';
            th.textContent = teks;
            kepala.append(th);
        });
        tabelStok.tHead.replaceChildren(kepala);

        tabelStok.tBodies[0].replaceChildren(...daftarGudang.map((gudang) => {
            const tr = document.createElement('tr');
            const dipilih = String(gudang.id) === selectGudang?.value;
            const nama = tr.insertCell();
            nama.dataset.label = 'Gudang';
            const tebal = document.createElement('strong');
            tebal.textContent = gudang.nama;
            nama.append(tebal);
            if (dipilih) nama.append(' ', buatBadge('Dipilih', 'badge-info'));
            kolom.forEach((k) => {
                const stok = parseFloat((petaStokTersedia[gudang.id] || {})[k.id] ?? '0');
                const td = tr.insertCell();
                td.className = 'num';
                td.dataset.label = k.nama;
                const sel = td.appendChild(document.createElement('div'));
                sel.append(`${formatAngka.format(stok)} ${k.satuan} `);
                const butuh = perlu.get(k.id);
                if (stok <= 0) sel.append(buatBadge('Kosong', 'badge-kritis'));
                else if (butuh > 0) sel.append(stok >= butuh ? buatBadge('Cukup', 'badge-aman') : buatBadge('Kurang', 'badge-waspada'));
            });
            return tr;
        }));
    }

    function buatBadge(teks, kelas) {
        const badge = document.createElement('span');
        badge.className = `badge ${kelas}`;
        badge.textContent = teks;
        return badge;
    }

    function saringPetugas() {
        if (!selectGudang || !selectPetugas) return;
        const opsiGudang = selectGudang.options[selectGudang.selectedIndex];
        const instansiId = opsiGudang ? opsiGudang.dataset.instansi : '';
        const nilaiSebelumnya = selectPetugas.value || selectPetugas.dataset.oldPetugas || '';
        const daftar = instansiId && petaPetugas[instansiId] ? petaPetugas[instansiId] : [];

        selectPetugas.innerHTML = '<option value="">Pilih petugas instansi</option>';
        daftar.forEach((ptg) => {
            const opt = document.createElement('option');
            opt.value = String(ptg.id);
            opt.textContent = `${ptg.nama} (${ptg.email})`;
            if (String(ptg.id) === String(nilaiSebelumnya)) {
                opt.selected = true;
            }
            selectPetugas.appendChild(opt);
        });
    }

    function isiDetailDariLaporan(daftarKebutuhan) {
        if (!wadahDetail || !templateBaris || !Array.isArray(daftarKebutuhan) || daftarKebutuhan.length === 0) {
            return;
        }

        wadahDetail.innerHTML = '';
        indeksBerikutnya = 0;

        daftarKebutuhan.forEach((item) => {
            const indeks = indeksBerikutnya++;
            const html = templateBaris.innerHTML.replaceAll('__INDEX__', String(indeks));
            wadahDetail.insertAdjacentHTML('beforeend', html);

            const baris = wadahDetail.lastElementChild;
            if (!baris) return;
            const selectKomoditas = baris.querySelector('select');
            const inputJumlah = baris.querySelector('[data-jumlah]');
            if (selectKomoditas) selectKomoditas.value = String(item.komoditas_id);
            if (inputJumlah) inputJumlah.value = String(Number(item.jumlah_dikirim)).replace('.', ',');
            perbaruiInfoStokBaris(baris);
        });
    }

    async function muatRekomendasi(laporanId) {
        if (!panelRekomendasi || !selectLaporan) return;
        if (!laporanId) {
            panelRekomendasi.hidden = true;
            return;
        }

        const urlTemplate = selectLaporan.dataset.urlRekomendasi || '';
        const url = urlTemplate.replace('__LAPORAN__', encodeURIComponent(laporanId));

        try {
            const respons = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!respons.ok) return;
            const data = await respons.json();

            panelRekomendasi.hidden = false;
            pesanRekomendasi.textContent = data.pesan || '';
            ringkasanRekomendasi.innerHTML = '';

            if (data.gudang_rekomendasi) {
                const p = document.createElement('p');
                p.textContent = `Gudang disarankan: ${data.gudang_rekomendasi.nama_gudang} (${data.gudang_rekomendasi.label_cakupan})`;
                ringkasanRekomendasi.appendChild(p);

                if (selectGudang) {
                    selectGudang.value = String(data.gudang_rekomendasi.gudang_id);
                    saringPetugas();
                }
            }

            if (Array.isArray(data.kebutuhan_laporan) && data.kebutuhan_laporan.length > 0) {
                isiDetailDariLaporan(data.kebutuhan_laporan);
            }

            perbaruiInfoStokSemuaBaris();
        } catch (err) {
            // Biarkan pengguna tetap dapat memilih gudang secara manual jika jaringan bermasalah.
        }
    }

    if (selectGudang) {
        selectGudang.addEventListener('change', () => {
            saringPetugas();
            perbaruiInfoStokSemuaBaris();
        });
        saringPetugas();
        perbaruiInfoStokSemuaBaris();
    }

    if (selectLaporan) {
        selectLaporan.addEventListener('change', () => muatRekomendasi(selectLaporan.value));
    }

    if (tombolTambah && wadahDetail && templateBaris) {
        tombolTambah.addEventListener('click', () => {
            const html = templateBaris.innerHTML.replaceAll('__INDEX__', String(indeksBerikutnya++));
            wadahDetail.insertAdjacentHTML('beforeend', html);
            perbaruiInfoStokSemuaBaris();
        });

        wadahDetail.addEventListener('change', (e) => {
            const baris = e.target.closest('.detail-baris');
            if (baris) perbaruiInfoStokSemuaBaris();
        });

        wadahDetail.addEventListener('input', (e) => {
            const baris = e.target.closest('.detail-baris');
            if (baris) perbaruiInfoStokSemuaBaris();
        });

        wadahDetail.addEventListener('click', (e) => {
            const tombolHapus = e.target.closest('.btn-hapus-item');
            if (!tombolHapus) return;
            if (wadahDetail.querySelectorAll('.detail-baris').length <= 1) return;
            tombolHapus.closest('.detail-baris')?.remove();
            perbaruiInfoStokSemuaBaris();
        });
    }
});
</script>
@endif
@endsection
