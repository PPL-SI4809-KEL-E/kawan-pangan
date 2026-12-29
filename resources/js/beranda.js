// Beranda publik v3 + PBI-15 Choropleth Drill-down (PSKE-69, lanjutan PSKE-96 & PSKE-106).
// Data diambil bertahap per level (Provinsi -> Kab/Kota -> Kecamatan) dari #peta-awal atau /api/peta;
// jika basis data belum siap, dipakai data simulasi agar pratinjau beranda tetap berjalan.

import './konfirmasi';

const LABEL = { aman: 'Aman', waspada: 'Waspada', kritis: 'Kritis', netral: 'Riwayat kurang' };
const LEVEL_UNIT = { 1: 'provinsi', 2: 'kabupaten/kota', 3: 'kecamatan' };
const STATUS_VALID = ['kritis', 'waspada', 'aman'];
const INDIKATOR_VALID = ['stok', 'kebutuhan', 'laporan'];

const gaya = getComputedStyle(document.documentElement);
const token = (nama, cadangan) => gaya.getPropertyValue(nama).trim() || cadangan;
const WARNA = {
    kritis: token('--fill-kritis', '#D2452B'),
    waspada: token('--fill-waspada', '#E2A23A'),
    aman: token('--fill-aman', '#5B9A4C'),
    netral: token('--fill-netral', '#A3ABA6'),
};
const TINTA = token('--color-text', '#17201C');

// Ambang status dari Superadmin (PSKE-106): Kritis < kritis, Aman > aman, sisanya Waspada.
const AMBANG = (() => {
    try {
        const isi = JSON.parse(document.getElementById('peta-ambang')?.textContent || 'null');
        if (Number.isFinite(isi?.kritis) && Number.isFinite(isi?.aman)) return isi;
    } catch {
        // Pakai nilai awal di bawah.
    }
    return { kritis: 14, aman: 30 };
})();

const KONFIG_INDIKATOR = {
    stok: {
        judul: 'Stok pangan',
        sebaranJudul: 'Saring menurut status stok',
        label: { kritis: 'Kritis', waspada: 'Waspada', aman: 'Aman', netral: 'Riwayat kurang' },
        hint: {
            kritis: `Kurang dari ${AMBANG.kritis} hari`,
            waspada: `${AMBANG.kritis} sampai ${AMBANG.aman} hari`,
            aman: `Lebih dari ${AMBANG.aman} hari`,
        },
        catatanNetral: (jumlah, unit, periode = 30) => `${angka.format(jumlah)} ${unit} berwarna abu: riwayat penyaluran belum ${periode} hari atau belum ada gudang terhubung.`,
        deskripsiUrut: 'Diurutkan dari stok yang paling cepat habis.',
    },
    kebutuhan: {
        judul: 'Kebutuhan pangan',
        sebaranJudul: 'Saring menurut tingkat kebutuhan',
        label: { kritis: 'Tinggi', waspada: 'Sedang', aman: 'Tercukupi', netral: 'Estimasi belum tersedia' },
        hint: {
            kritis: `Cukup kurang dari ${AMBANG.kritis} hari teoretis`,
            waspada: `${AMBANG.kritis} sampai ${AMBANG.aman} hari teoretis`,
            aman: `Lebih dari ${AMBANG.aman} hari teoretis`,
        },
        catatanNetral: (jumlah, unit) => `${angka.format(jumlah)} ${unit} berwarna abu: estimasi ketahanan belum tersedia. Kebutuhan harian bisa dihitung dari data penduduk dan standar per kapita.`,
        deskripsiUrut: 'Diurutkan dari tingkat kebutuhan pangan tertinggi.',
    },
    laporan: {
        judul: 'Laporan kebutuhan',
        sebaranJudul: 'Saring menurut urgensi laporan',
        label: { kritis: 'Darurat / Tinggi', waspada: 'Sedang', aman: 'Rendah', netral: 'Belum ada laporan' },
        hint: {
            kritis: 'Ada laporan darurat atau tinggi',
            waspada: 'Urgensi tertinggi sedang',
            aman: 'Hanya laporan urgensi rendah',
        },
        catatanNetral: (jumlah, unit) => `${angka.format(jumlah)} ${unit} berwarna abu: belum ada laporan kebutuhan aktif.`,
        deskripsiUrut: 'Diurutkan dari laporan aktif paling mendesak.',
    },
};

function labelStatusUntuk(status, indikator = 'stok') {
    const cfg = KONFIG_INDIKATOR[indikator] ?? KONFIG_INDIKATOR.stok;
    return cfg.label[status] ?? LABEL[status] ?? status;
}

function statusWilayahUntuk(w, indikator = 'stok') {
    if (indikator === 'kebutuhan') {
        const s = w?.indikator_kebutuhan?.status;
        return STATUS_VALID.includes(s) ? s : 'netral';
    }
    if (indikator === 'laporan') {
        const s = w?.indikator_laporan?.status;
        return STATUS_VALID.includes(s) ? s : 'netral';
    }
    const s = w?.indikator_stok?.status ?? w?.status;
    return STATUS_VALID.includes(s) ? s : 'netral';
}

function statusDesaUntuk(d, indikator = 'stok') {
    return statusWilayahUntuk(d, indikator);
}

const angka = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const angkaDesimal = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const tanggal = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta', timeZoneName: 'short' });

function buatSimulasi() {
    const dasar = [
        ['coblong', 'Coblong', -6.8915, 107.6107, 46, 18420],
        ['sukajadi', 'Sukajadi', -6.8846, 107.5944, 52, 21760],
        ['cicendo', 'Cicendo', -6.9058, 107.5884, 24, 9315],
        ['bojongloa-kaler', 'Bojongloa Kaler', -6.9268, 107.5875, 9, 3180],
        ['kiaracondong', 'Kiaracondong', -6.9256, 107.6463, 17, 6940],
        ['lengkong', 'Lengkong', -6.9310, 107.6233, 38, 12605],
        ['bandung-kidul', 'Bandung Kidul', -6.9578, 107.6311, 12, 4275],
        ['rancasari', 'Rancasari', -6.9506, 107.6763, 61, 15880],
        ['arcamanik', 'Arcamanik', -6.9150, 107.6766, 28, 8430],
        ['cibeunying-kidul', 'Cibeunying Kidul', -6.9076, 107.6466, 33, 11090],
    ];

    return dasar.map(([id, nama, lat, lng, hari, stokKg], i) => {
        const status = statusDariHari(hari);
        const jam = (n) => new Date(Date.UTC(2026, 10, 17 - n, 1 + ((i * 3 + n * 5) % 9), (i * 17 + n * 11) % 60)).toISOString();
        const berasJml = Math.round(stokKg * 0.78);
        const minyakJml = Math.round(stokKg * 0.09);
        const gulaJml = Math.round(stokKg * 0.13);
        const berasPakai = Math.max(1, Math.round(berasJml / hari));
        const minyakPakai = Math.max(1, Math.round(minyakJml / Math.round(hari * 1.3)));
        const gulaPakai = Math.max(1, Math.round(gulaJml / Math.max(3, Math.round(hari * 0.8))));
        return {
            id,
            nama,
            kota: 'Kota Bandung',
            lat,
            lng,
            status,
            hari,
            stok_kg: berasJml + gulaJml,
            rekap_satuan: [
                { satuan: 'kg', stok_tersedia: berasJml + gulaJml },
                { satuan: 'liter', stok_tersedia: minyakJml },
            ],
            gudang: `Gudang Kecamatan ${nama}`,
            kelengkapan_gudang: { lengkap: 1, total: 1, teks: '1 dari 1 gudang lengkap' },
            diperbarui: jam(0),
            komoditas: [
                { nama: 'Beras medium', jumlah: berasJml, satuan: 'kg', penggunaan_harian: berasPakai, hari },
                { nama: 'Minyak goreng', jumlah: minyakJml, satuan: 'liter', penggunaan_harian: minyakPakai, hari: Math.round(hari * 1.3) },
                { nama: 'Gula pasir', jumlah: gulaJml, satuan: 'kg', penggunaan_harian: gulaPakai, hari: Math.max(3, Math.round(hari * 0.8)) },
            ],
            aktivitas: [
                { jenis: 'keluar', judul: `Penyaluran ${angka.format(Math.round(stokKg * 0.06))} kg beras ke kelurahan`, waktu: jam(0) },
                { jenis: 'masuk', judul: `Penerimaan ${angka.format(Math.round(stokKg * 0.11))} kg beras dari gudang induk`, waktu: jam(1) },
                { jenis: i % 3 === 0 ? 'rusak' : 'keluar', judul: i % 3 === 0 ? `${angka.format(40 + i * 7)} kg beras rusak karena lembap` : `Penyaluran ${angka.format(Math.round(stokKg * 0.04))} kg gula pasir`, waktu: jam(3) },
            ],
        };
    });
}

function bacaPayloadAwal() {
    try {
        const awal = JSON.parse(document.getElementById('peta-awal')?.textContent || 'null');
        if (awal && Array.isArray(awal.wilayah)) return awal;
    } catch {
        // Lanjut periksa fallback #peta-data.
    }
    try {
        const isi = JSON.parse(document.getElementById('peta-data')?.textContent || 'null');
        if (Array.isArray(isi)) {
            return {
                level: 3,
                level_nama: 'Kecamatan',
                kode_induk: null,
                breadcrumbs: [],
                daftar_komoditas: [],
                geojson_url: '/geojson/kecamatan/32.73.json',
                wilayah: isi,
            };
        }
    } catch {
        // Data rusak: tetap tampilkan simulasi supaya halaman tidak kosong.
    }
    return null;
}

// Status dan hari selalu dibaca bersama: status di luar tiga nilai atau hari kosong dianggap riwayat kurang.
function rapikan(w) {
    const hari = Number.isFinite(Number(w.hari)) && w.hari !== null && w.hari !== '' ? Number(w.hari) : null;
    const status = hari !== null && STATUS_VALID.includes(w.status) ? w.status : 'netral';
    return {
        ...w,
        hari,
        status,
        stok_kg: Number(w.stok_kg) || 0,
        rekap_satuan: Array.isArray(w.rekap_satuan) ? w.rekap_satuan : [],
        komoditas: w.komoditas ?? [],
        aktivitas: w.aktivitas ?? [],
    };
}

function adaStok(w) {
    if (Array.isArray(w.rekap_satuan) && w.rekap_satuan.length) {
        return w.rekap_satuan.some((s) => Number(s.stok_tersedia) > 0);
    }
    if (Array.isArray(w.komoditas) && w.komoditas.length) {
        return w.komoditas.some((k) => Number(k.jumlah) > 0);
    }
    return (Number(w.stok_kg) || 0) > 0;
}

function teksRekapStok(w) {
    if (Array.isArray(w.rekap_satuan) && w.rekap_satuan.length) {
        return w.rekap_satuan
            .map((s) => `${angkaDesimal.format(Number(s.stok_tersedia) || 0)} ${s.satuan}`)
            .join(' · ');
    }
    return `${angkaDesimal.format(Number(w.stok_kg) || 0)} kg`;
}

function teksRekapKebutuhan(w) {
    const rekap = new Map();
    for (const item of w.skenario_teoretis?.komoditas ?? []) {
        const satuan = String(item.satuan ?? '').trim().toLocaleLowerCase('id');
        const jumlah = Number(item.kebutuhan_harian);
        if (!item.tersedia || !satuan || item.kebutuhan_harian == null || !Number.isFinite(jumlah) || jumlah < 0) continue;
        rekap.set(satuan, (rekap.get(satuan) ?? 0) + jumlah);
    }

    return [...rekap].map(([satuan, jumlah]) => `${angkaDesimal.format(jumlah)} ${satuan}/hari`).join(' · ');
}

// Stok per satuan; data simulasi atau payload lama tanpa rekap_satuan dianggap kg.
function daftarStokPerSatuan(w) {
    if (Array.isArray(w.rekap_satuan) && w.rekap_satuan.length) {
        return w.rekap_satuan.map((s) => ({
            satuan: String(s.satuan ?? '').trim().toLocaleLowerCase('id'),
            jumlah: Math.max(0, Number(s.stok_tersedia) || 0),
        }));
    }
    return [{ satuan: 'kg', jumlah: Math.max(0, Number(w.stok_kg) || 0) }];
}

// Porsi stok (0–1) tiap wilayah terhadap stok terbesar di level yang sama, dibandingkan per satuan
// supaya kg dan liter tidak pernah dijumlahkan. Wilayah dengan beberapa satuan memakai porsi terbesarnya.
function buatSkalaStok(daftar) {
    const maks = new Map();
    daftar.forEach((w) => daftarStokPerSatuan(w).forEach(({ satuan, jumlah }) => {
        maks.set(satuan, Math.max(maks.get(satuan) ?? 0, jumlah));
    }));
    return (w) => daftarStokPerSatuan(w).reduce((porsi, { satuan, jumlah }) => {
        const batas = maks.get(satuan) ?? 0;
        return batas > 0 ? Math.max(porsi, jumlah / batas) : porsi;
    }, 0);
}

function statusDariHari(hari) {
    if (hari === null || hari === undefined || !Number.isFinite(Number(hari))) return 'netral';
    return hari < AMBANG.kritis ? 'kritis' : hari > AMBANG.aman ? 'aman' : 'waspada';
}

// Dibulatkan ke bawah supaya 13,6 hari tidak tampil "14 hari" dengan status Kritis.
function teksHari(hari) {
    if (hari === null) return null;
    if (hari < 1) return '< 1';
    return angka.format(Math.floor(hari));
}

function normalisasiNama(nama) {
    return String(nama || '')
        .toLocaleLowerCase('id')
        .replace(/^(kabupaten|kab\.?|kota\s+adm\.?|kota|kecamatan|kec\.?|provinsi|prov\.?)\s+/i, '')
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();
}

function cariWilayahUntukFeature(feature, byKode, byNama) {
    const props = feature?.properties ?? {};
    const kodeKandidat = [props.kode_wilayah, props.KODE_WILAYAH, props.kode, props.KDPKAB, props.KODE_PROV, props.KDCPUM];
    for (const k of kodeKandidat) {
        if (!k) continue;
        const hit = byKode.get(String(k).trim());
        if (hit) return hit;
    }

    const namaKandidat = [props.nama, props.NAMOBJ, props.NAME_3, props.NAME_2, props.NAME_1, props.WADMKC, props.WADMKK, props.WADMPR];
    for (const n of namaKandidat) {
        if (!n) continue;
        const hit = byNama.get(normalisasiNama(n));
        if (hit) return hit;
    }
    return null;
}

function el(tag, kelas, teks) {
    const node = document.createElement(tag);
    if (kelas) node.className = kelas;
    if (teks !== undefined && teks !== null) node.textContent = teks;
    return node;
}

function ikon(nama, kelas = 'icon icon-sm') {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', kelas);
    svg.setAttribute('aria-hidden', 'true');
    const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
    use.setAttribute('href', `#${nama}`);
    svg.append(use);
    return svg;
}

function badge(status, indikator = 'stok') {
    return el('span', `badge badge-${status === 'netral' ? 'netral' : status}`, labelStatusUntuk(status, indikator));
}

function bungkusSimulasi(daftar, geojsonUrl = '/geojson/kecamatan/32.73.json') {
    return {
        level: 3,
        level_nama: 'Kecamatan',
        kode_induk: null,
        breadcrumbs: [],
        daftar_komoditas: [],
        geojson_url: geojsonUrl,
        wilayah: daftar,
    };
}

async function siapkanData() {
    const asli = bacaPayloadAwal();
    if (asli && asli.wilayah.length) return { payload: asli, simulasi: false };

    // Toggle data uji hanya ada saat `npm run dev`, tidak ikut ke build produksi.
    if (import.meta.env.DEV) {
        const { dataUji, pasangToggle } = await import('./beranda-uji.js');
        const pilihan = new URLSearchParams(window.location.search).get('data');
        pasangToggle(pilihan);
        const uji = dataUji(pilihan, buatSimulasi);
        if (uji) {
            return {
                payload: bungkusSimulasi(uji, pilihan === 'banyak' ? null : '/geojson/kecamatan/32.73.json'),
                simulasi: true,
            };
        }
    }
    if (asli) return { payload: asli, simulasi: false };
    return { payload: bungkusSimulasi(buatSimulasi()), simulasi: true };
}

async function mulai() {
    const awal = await siapkanData();
    const simulasi = awal.simulasi;
    if (!simulasi) document.getElementById('peta-sumber')?.setAttribute('hidden', '');

    const daftar = document.getElementById('peta-list');
    const kosong = document.getElementById('peta-kosong');
    const cari = document.getElementById('peta-cari');
    const cariLabel = document.getElementById('peta-cari-label');
    const detail = document.getElementById('peta-detail');
    const breadcrumbNav = document.getElementById('peta-breadcrumb');
    const judulIndikatorEl = document.getElementById('peta-judul-indikator');
    const levelLabel = document.getElementById('peta-level-label');
    const cakupanEl = document.getElementById('peta-cakupan');
    const sebaranJudulEl = document.getElementById('sebaran-judul');
    const tombolIndikator = [...document.querySelectorAll('[data-indikator]')];
    const komoditasWrap = document.getElementById('peta-komoditas-wrap');
    const komoditasSelect = document.getElementById('peta-komoditas');
    const drillWrap = document.getElementById('peta-drill-wrap');
    const drillBtn = document.getElementById('peta-drill-btn');
    const drillLabel = document.getElementById('peta-drill-label');
    const lapisanWrap = document.getElementById('peta-lapisan');
    const toggleGudang = document.getElementById('toggle-gudang');
    const toggleDesa = document.getElementById('toggle-desa');
    const toggleBelumTercakup = document.getElementById('toggle-belum-tercakup');
    const jumlahGudangPetaEl = document.getElementById('jumlah-gudang-peta');
    const jumlahDesaPetaEl = document.getElementById('jumlah-desa-peta');
    const jumlahBelumTercakupEl = document.getElementById('jumlah-belum-tercakup');
    const kecamatanWrap = document.getElementById('peta-kecamatan-wrap');
    const kecamatanSelect = document.getElementById('peta-filter-kecamatan');
    const tombolFilter = [...document.querySelectorAll('[data-filter]')];
    const desktop = window.matchMedia('(min-width: 1024px)');

    const cacheApi = new Map();
    const cacheDesa = new Map();
    const cacheGeo = new Map();
    if (!simulasi && awal.payload?.level === 1 && !awal.payload?.kode_induk) {
        cacheApi.set('1::', awal.payload);
    }

    let filter = 'semua';
    let indikatorAktif = INDIKATOR_VALID.includes(awal.payload?.indikator) ? awal.payload.indikator : 'stok';
    let terpilih = null;
    let tampilkanGudang = toggleGudang ? toggleGudang.checked : true;
    let tampilkanDesa = toggleDesa ? toggleDesa.checked : true;
    let kecamatanFilterDesa = '';
    let daftarDesaAktif = [];
    let hanyaBelumTercakup = false;
    let data = [];
    let urut = [];
    let payloadAktif = awal.payload;
    let komoditasAktif = awal.payload?.komoditas_id ? String(awal.payload.komoditas_id) : '';
    let renderToken = 0;

    const baris = new Map();
    const penanda = new Map();

    // Peta dasar OSM; warnanya dibuat abu lewat CSS (.atlas-canvas .leaflet-tile-pane) supaya warna status paling menonjol.
    const L = window.L;
    // Peta dikunci ke Indonesia: tidak bisa digeser keluar kotak ini dan tidak bisa zoom out sampai negara lain terlihat.
    const BATAS_INDONESIA = L ? L.latLngBounds([-11.6, 94.4], [6.6, 141.6]) : null;
    const peta = L ? L.map('map', {
        zoomControl: false,
        scrollWheelZoom: true,
        zoomSnap: 0.5,
        maxBounds: BATAS_INDONESIA.pad(0.05),
        maxBoundsViscosity: 1,
        worldCopyJump: false,
    }) : null;
    const grupLapisan = peta && L ? L.featureGroup().addTo(peta) : null;
    const grupGudang = peta && L ? L.featureGroup().addTo(peta) : null;
    const grupDesa = peta && L ? L.featureGroup().addTo(peta) : null;
    if (peta) {
        L.control.zoom({ position: 'bottomright' }).addTo(peta);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            noWrap: true,
            bounds: BATAS_INDONESIA.pad(0.1),
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(peta);
        kunciZoomMinimum();
        peta.on('resize', kunciZoomMinimum);
        const ukurIkonGudang = () => peta.getContainer().classList.toggle('is-jauh', peta.getZoom() < 10);
        peta.on('zoomend', ukurIkonGudang);
        ukurIkonGudang();
        pasangMaskerIndonesia();
    } else {
        const gagal = el('p', 'atlas-gagal', 'Peta belum bisa dimuat. Daftar wilayah di samping tetap bisa dipakai.');
        document.getElementById('map').append(gagal);
    }

    // Petunjuk singkat supaya warga tahu wilayah bisa dibuka sampai kecamatan.
    function petunjukBuka() {
        const contoh = data.find((w) => w.bisa_drill_down);
        return contoh ? ` Ketuk satu wilayah, lalu pilih Buka untuk melihat ${LEVEL_UNIT[(contoh.level ?? 1) + 1] ?? 'wilayah'} di dalamnya.` : '';
    }

    // Zoom terjauh = zoom saat seluruh Indonesia pas di layar, supaya negara tetangga tidak ikut terlihat.
    function kunciZoomMinimum() {
        const zoomPas = peta.getBoundsZoom(BATAS_INDONESIA, false);
        const zoomMin = Math.max(3, Math.floor(zoomPas * 2) / 2);
        peta.setMinZoom(zoomMin);
        if (peta.getZoom() < zoomMin) peta.setZoom(zoomMin);
    }

    // Masker: area di luar daratan Indonesia ditutup warna latar, jadi negara tetangga di dalam kotak batas tidak menonjol.
    // Garis daratan dari public/geojson/indonesia.json (GADM kecamatan yang digabung dan disederhanakan).
    async function pasangMaskerIndonesia() {
        const geo = await ambilGeoJson('/geojson/indonesia.json');
        if (!geo?.geometry?.coordinates) return;
        peta.createPane('masker');
        peta.getPane('masker').style.zIndex = 350;
        peta.getPane('masker').style.pointerEvents = 'none';
        const dunia = [[-89, -179.9], [-89, 179.9], [89, 179.9], [89, -179.9]];
        const lubang = geo.geometry.coordinates.map((poligon) => poligon[0].map(([lng, lat]) => [lat, lng]));
        const warna = getComputedStyle(document.documentElement).getPropertyValue('--color-canvas').trim() || '#E7EDF5';
        L.polygon([dunia, ...lubang], {
            pane: 'masker',
            interactive: false,
            stroke: false,
            fillColor: warna,
            fillOpacity: 0.88,
        }).addTo(peta);
    }

    async function ambilGeoJson(url) {
        if (!url) return null;
        if (cacheGeo.has(url)) return cacheGeo.get(url);
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return null;
            const json = await res.json();
            cacheGeo.set(url, json);
            return json;
        } catch {
            return null;
        }
    }

    function gayaLapisan(w, aktif) {
        const poligon = penanda.get(w?.id)?.options?.className === 'peta-polygon';
        const belumTercakup = Boolean(w?.belum_tercakup);
        const statusAktif = statusWilayahUntuk(w, indikatorAktif);
        const warnaIsi = WARNA[statusAktif] ?? WARNA.netral;
        const warnaGaris = aktif ? TINTA : (belumTercakup ? '#B3321C' : '#FFFFFF');
        const putus = belumTercakup ? '5 4' : null;
        if (poligon) {
            return aktif
                ? { color: warnaGaris, weight: 2.8, dashArray: putus, fillColor: warnaIsi, fillOpacity: 0.92 }
                : { color: warnaGaris, weight: belumTercakup ? 2 : 1.6, dashArray: putus, fillColor: warnaIsi, fillOpacity: belumTercakup ? 0.58 : 0.78 };
        }
        return aktif
            ? { color: warnaGaris, weight: 3, dashArray: putus, fillColor: warnaIsi, fillOpacity: 1 }
            : { color: warnaGaris, weight: 2, dashArray: putus, fillColor: warnaIsi, fillOpacity: 1 };
    }

    // PSKE-145 (PBI-28): Gambar marker gudang aktif beserta lingkaran radius jangkauannya di peta.
    function buatPopupGudang(g) {
        const box = el('div', 'gudang-popup');
        box.append(el('strong', '', g.nama));
        if (g.instansi) box.append(el('span', 'gudang-popup-meta', g.instansi));
        const teksRadius = `${angka.format(g.radius_km)} km${g.radius_bawaan ? ' (bawaan)' : ''}`;
        box.append(el('span', '', `Radius jangkauan: ${teksRadius}`));
        box.append(el('span', '', `Cakupan tercatat: ${angka.format(g.jumlah_cakupan ?? 0)} kecamatan`));
        if (g.alamat) box.append(el('span', 'gudang-popup-meta', g.alamat));
        return box;
    }

    function gambarGudang(map, Leaflet, payload) {
        if (!map || !Leaflet || !grupGudang) return;
        grupGudang.clearLayers();
        if (!tampilkanGudang) return;

        const daftarGudang = Array.isArray(payload?.gudang) ? payload.gudang : [];
        const warnaUtama = token('--color-primary', '#0E5E6F');
        const ikonGudang = Leaflet.divIcon({
            className: 'peta-gudang-pin-wrap',
            html: '<span class="peta-gudang-pin" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 21V9l9-5 9 5v12"/><path d="M7 21v-8h10v8"/><path d="M7 17h10"/></svg></span>',
            iconSize: [26, 26],
            iconAnchor: [13, 13],
        });

        daftarGudang.forEach((g) => {
            if (!Number.isFinite(Number(g.lat)) || !Number.isFinite(Number(g.lng))) return;
            const latLng = [Number(g.lat), Number(g.lng)];
            const radiusKm = Number(g.radius_km) > 0 ? Number(g.radius_km) : 15;

            Leaflet.circle(latLng, {
                radius: radiusKm * 1000,
                color: warnaUtama,
                weight: 1.5,
                dashArray: '5 5',
                fillColor: warnaUtama,
                fillOpacity: 0.08,
                interactive: false,
                className: 'peta-radius-gudang',
            }).addTo(grupGudang);

            const marker = Leaflet.marker(latLng, {
                icon: ikonGudang,
                zIndexOffset: 500,
            }).addTo(grupGudang);

            marker.bindTooltip(`${g.nama} · radius ${angka.format(radiusKm)} km`, { direction: 'top', offset: [0, -12] });
            marker.bindPopup(buatPopupGudang(g));
        });
    }

    function buatPopupDesa(d) {
        const box = el('div', 'desa-popup');
        box.append(el('strong', '', d.nama));
        const subLokasi = d.nama_kecamatan ? `Kec. ${d.nama_kecamatan}` : (d.kode_kecamatan || '');
        if (subLokasi) box.append(el('span', 'desa-popup-meta', subLokasi));
        if (Number.isFinite(Number(d.jumlah_penduduk)) && Number(d.jumlah_penduduk) > 0) {
            box.append(el('span', '', `Penduduk: ${angka.format(Number(d.jumlah_penduduk))} jiwa`));
        }

        const stokInfo = d.indikator_stok ?? {};
        const hariStok = teksHari(stokInfo.hari);
        const teksStok = hariStok === null
            ? 'Stok kecamatan: belum dihitung'
            : `Stok kecamatan: ${hariStok} hari (${teksRekapStok(stokInfo)})`;
        box.append(el('span', '', teksStok));

        const kebutuhanInfo = d.indikator_kebutuhan ?? {};
        const rekapKebutuhan = kebutuhanInfo.rekap_kebutuhan ?? [];
        if (rekapKebutuhan.length) {
            const teks = rekapKebutuhan.map((r) => `${angkaDesimal.format(Number(r.kebutuhan_harian) || 0)} ${r.satuan}/hari`).join(' · ');
            box.append(el('span', '', `Kebutuhan harian: ${teks}`));
        }

        const laporanInfo = d.indikator_laporan ?? {};
        const jmlLaporan = Number(laporanInfo.jumlah_aktif) || 0;
        const teksLaporan = jmlLaporan > 0
            ? `Laporan aktif: ${angka.format(jmlLaporan)} (${laporanInfo.urgensi_tertinggi || 'AKTIF'})`
            : 'Laporan aktif: 0';
        box.append(el('span', 'desa-popup-meta', teksLaporan));

        return box;
    }

    function gambarDesa(map, Leaflet, daftarDesa) {
        if (!map || !Leaflet || !grupDesa) return;
        grupDesa.clearLayers();
        if (!tampilkanDesa || !Array.isArray(daftarDesa)) return;

        daftarDesa.forEach((d) => {
            if (!Number.isFinite(Number(d.lat)) || !Number.isFinite(Number(d.lng))) return;
            const statusDesa = statusDesaUntuk(d, indikatorAktif);
            const marker = Leaflet.circleMarker([Number(d.lat), Number(d.lng)], {
                radius: 6.5,
                color: '#FFFFFF',
                weight: 2,
                fillColor: WARNA[statusDesa],
                fillOpacity: 0.95,
                className: 'peta-desa-marker',
            }).addTo(grupDesa);

            const kecLabel = d.nama_kecamatan ? ` · Kec. ${d.nama_kecamatan}` : '';
            marker.bindTooltip(`${d.nama}${kecLabel} (${labelStatusUntuk(statusDesa, indikatorAktif)})`, { direction: 'top', offset: [0, -8] });
            marker.bindPopup(buatPopupDesa(d));
        });
    }

    function renderFilterKecamatanDesa(daftarKecamatan) {
        if (!kecamatanWrap || !kecamatanSelect) return;
        const daftarK = Array.isArray(daftarKecamatan) ? daftarKecamatan : [];
        if (simulasi || !daftarK.length) {
            kecamatanWrap.hidden = true;
            kecamatanSelect.replaceChildren(new Option('Semua kecamatan (marker desa)', ''));
            return;
        }

        const opsi = [new Option('Semua kecamatan (marker desa)', '')];
        daftarK.forEach((k) => {
            const label = k.jumlah_desa > 0
                ? `${k.nama} (${angka.format(k.jumlah_desa)} desa)`
                : k.nama;
            opsi.push(new Option(label, String(k.kode)));
        });
        kecamatanSelect.replaceChildren(...opsi);
        kecamatanSelect.value = daftarK.some((k) => String(k.kode) === kecamatanFilterDesa)
            ? kecamatanFilterDesa
            : '';
        kecamatanWrap.hidden = false;
    }

    async function muatMarkerDesa(tokenIni, { fokus = false } = {}) {
        if (simulasi) return;
        const kodeInduk = payloadAktif?.kode_induk ?? '';
        const kodeKec = kecamatanFilterDesa || '';
        const kunci = `${kodeKec}:${kodeInduk}:${komoditasAktif}`;

        let json = cacheDesa.get(kunci);
        if (!json) {
            const params = new URLSearchParams();
            if (kodeKec) params.set('kode_kecamatan', kodeKec);
            else if (kodeInduk) params.set('kode_induk', kodeInduk);
            if (komoditasAktif) params.set('komoditas_id', String(komoditasAktif));

            try {
                const res = await fetch(`/api/peta/desa?${params.toString()}`, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                json = await res.json();
                cacheDesa.set(kunci, json);
            } catch {
                return;
            }
        }

        if (tokenIni !== renderToken) return;

        daftarDesaAktif = Array.isArray(json?.desa) ? json.desa : [];
        const teksJumlahDesa = angka.format(daftarDesaAktif.length);
        if (jumlahDesaPetaEl) jumlahDesaPetaEl.textContent = teksJumlahDesa;
        if (toggleDesa) toggleDesa.setAttribute('aria-label', `Marker desa ${teksJumlahDesa}`);
        if (lapisanWrap && daftarDesaAktif.length > 0) lapisanWrap.hidden = false;

        renderFilterKecamatanDesa(json?.daftar_kecamatan ?? []);
        gambarDesa(peta, L, daftarDesaAktif);

        if (fokus && peta && grupDesa && daftarDesaAktif.length > 0) {
            const boundsDesa = grupDesa.getBounds();
            if (boundsDesa.isValid()) {
                peta.flyToBounds(boundsDesa, { padding: [56, 56], maxZoom: 13, duration: 0.45 });
            }
        }
    }

    function tandai(id, aktif) {
        const lapis = penanda.get(id);
        if (!lapis) return;
        const w = data.find((x) => x.id === id);
        lapis.setStyle(gayaLapisan(w, aktif));
        if (aktif) lapis.bringToFront?.();
    }

    async function gambarWilayah(map, Leaflet, payload, tokenRender) {
        if (!map || !grupLapisan) return;
        grupLapisan.clearLayers();
        penanda.clear();

        const byKode = new Map();
        const byNama = new Map();
        data.forEach((w) => {
            if (w.kode_wilayah) byKode.set(String(w.kode_wilayah).trim(), w);
            byKode.set(String(w.id).trim(), w);
            const kunciNama = normalisasiNama(w.nama);
            if (kunciNama && !byNama.has(kunciNama)) byNama.set(kunciNama, w);
        });

        const matchedIds = new Set();
        const matchedLayers = [];
        const geo = await ambilGeoJson(payload?.geojson_url);
        if (tokenRender !== renderToken) return;

        let geoBounds = null;
        if (geo && Array.isArray(geo.features)) {
            const geoLapis = Leaflet.geoJSON(geo, {
                style(feature) {
                    const w = cariWilayahUntukFeature(feature, byKode, byNama);
                    if (w) {
                        const belum = Boolean(w.belum_tercakup);
                        const statusW = statusWilayahUntuk(w, indikatorAktif);
                        return {
                            color: belum ? '#B3321C' : '#FFFFFF',
                            weight: belum ? 2 : 1.6,
                            dashArray: belum ? '5 4' : null,
                            opacity: 1,
                            fillColor: WARNA[statusW],
                            fillOpacity: belum ? 0.58 : 0.78,
                            className: 'peta-polygon',
                        };
                    }
                    return {
                        color: '#C9CEC6',
                        weight: 1,
                        opacity: 0.75,
                        fillColor: '#E8ECE6',
                        fillOpacity: 0.35,
                        className: 'peta-polygon-kosong',
                    };
                },
                onEachFeature(feature, layer) {
                    const w = cariWilayahUntukFeature(feature, byKode, byNama);
                    if (w) {
                        matchedIds.add(w.id);
                        matchedLayers.push(layer);
                        penanda.set(w.id, layer);

                        const hintBelum = w.belum_tercakup ? ' · belum tercakup gudang' : '';
                        const hintDrill = w.bisa_drill_down ? ' (klik ganda untuk buka)' : '';
                        const statusW = statusWilayahUntuk(w, indikatorAktif);
                        layer.bindTooltip(`${w.nama}, ${labelStatusUntuk(statusW, indikatorAktif)}${hintBelum}${hintDrill}`, { sticky: true });
                        layer.on('click', () => pilih(w.id, { dariPeta: true }));
                        layer.on('mouseover', () => {
                            if (terpilih !== w.id) layer.setStyle({ fillOpacity: 0.9, weight: 2.4 });
                        });
                        layer.on('mouseout', () => {
                            if (terpilih !== w.id) {
                                const belum = Boolean(w.belum_tercakup);
                                layer.setStyle({ fillOpacity: belum ? 0.58 : 0.78, weight: belum ? 2 : 1.6 });
                            }
                        });
                        if (w.bisa_drill_down) {
                            layer.on('dblclick', (e) => {
                                Leaflet.DomEvent.stop(e);
                                bukaLevel(w.level + 1, w.kode_wilayah, komoditasAktif);
                            });
                        }
                    } else {
                        const namaGeo = feature?.properties?.nama || feature?.properties?.NAMOBJ || feature?.properties?.NAME_3 || 'Wilayah';
                        layer.bindTooltip(`${namaGeo} (belum ada data)`, { sticky: true });
                    }
                },
            }).addTo(grupLapisan);

            const b = geoLapis.getBounds();
            if (b.isValid()) geoBounds = b;
        }

        // Fallback titik koordinat bagi wilayah yang belum terpetakan di berkas GeoJSON
        const tanpaPolygon = data.filter((w) => !matchedIds.has(w.id) && Number.isFinite(w.lat) && Number.isFinite(w.lng));
        if (tanpaPolygon.length) {
            const porsiStok = buatSkalaStok(data);
            tanpaPolygon.forEach((w) => {
                const statusW = statusWilayahUntuk(w, indikatorAktif);
                const lapis = Leaflet.circleMarker([w.lat, w.lng], {
                    radius: 7 + Math.sqrt(porsiStok(w)) * 9,
                    color: '#FFFFFF',
                    weight: 2,
                    fillColor: WARNA[statusW],
                    fillOpacity: 1,
                    className: 'peta-titik',
                }).addTo(grupLapisan);
                lapis.bindTooltip(`${w.nama}, ${labelStatusUntuk(statusW, indikatorAktif)}`, { direction: 'top', offset: [0, -8] });
                lapis.on('click', () => pilih(w.id, { dariPeta: true }));
                if (w.bisa_drill_down) {
                    lapis.on('dblclick', (e) => {
                        Leaflet.DomEvent.stop(e);
                        bukaLevel(w.level + 1, w.kode_wilayah, komoditasAktif);
                    });
                }
                penanda.set(w.id, lapis);
                matchedLayers.push(lapis);
            });
        }

        // Terapkan filter aktif dan tandai item terpilih jika masih ada
        terapkanFilter();
        if (terpilih && penanda.has(terpilih)) tandai(terpilih, true);

        // Bingkai peta sesuai cakupan level yang sedang dibuka
        const matchedBounds = matchedLayers.length ? Leaflet.featureGroup(matchedLayers).getBounds() : null;
        if ((payload?.level ?? 3) === 1 && matchedBounds?.isValid() && matchedLayers.length <= 5) {
            map.fitBounds(matchedBounds, { padding: [48, 48], maxZoom: 8 });
        } else if (geoBounds?.isValid()) {
            map.fitBounds(geoBounds, { padding: [40, 40], maxZoom: 13 });
        } else if (matchedBounds?.isValid()) {
            map.fitBounds(matchedBounds, { padding: [48, 48], maxZoom: 13 });
        } else {
            map.setView([-2.5, 118], 5);
        }
    }

    function buatBaris(w) {
        const li = el('li');
        const tombol = el('button', 'wil-row');
        const statusW = statusWilayahUntuk(w, indikatorAktif);
        tombol.type = 'button';
        tombol.dataset.status = statusW;
        tombol.dataset.id = w.id;

        const utama = el('span', 'wil-row-main');
        const subText = w.bisa_drill_down
            ? `${w.kota ? `${w.kota} · ` : ''}${angka.format(w.jumlah_anak)} ${LEVEL_UNIT[w.level + 1] ?? 'wilayah'}`
            : (w.kota ?? '');
        const sub = el('span', 'wil-row-sub', subText);
        if (subText) sub.title = subText;
        utama.append(el('span', 'wil-row-name', w.nama), sub);
        if (w.belum_tercakup) {
            utama.append(el('span', 'wil-row-uncovered', 'Belum tercakup'));
        }

        const kanan = el('span', 'wil-row-figure');
        const utamaAngka = el('span', 'wil-row-days');
        let subKanan = '';
        let ringkas = '';

        if (indikatorAktif === 'kebutuhan') {
            const keb = w.indikator_kebutuhan ?? {};
            const hariT = teksHari(keb.hari_teoretis ?? null);
            const kebutuhanHarian = teksRekapKebutuhan(w);
            const adaLaporan = Number(keb.kebutuhan_laporan) > 0;
            if (hariT !== null) {
                utamaAngka.append(el('b', '', hariT), 'hari');
                ringkas = `kebutuhan cukup ${hariT} hari teoretis`;
            } else if (kebutuhanHarian) {
                utamaAngka.classList.add('wil-row-rekap-kebutuhan');
                utamaAngka.append(el('b', '', kebutuhanHarian));
                ringkas = adaLaporan ? 'ada kebutuhan dari laporan aktif' : 'estimasi ketahanan belum tersedia';
            } else if (adaLaporan) {
                utamaAngka.append(el('b', '', angkaDesimal.format(Number(keb.kebutuhan_laporan))), 'butuh');
                ringkas = 'ada kebutuhan dari laporan aktif';
            } else {
                utamaAngka.append('Kebutuhan belum dihitung');
                ringkas = 'kebutuhan harian belum dihitung';
            }
            subKanan = hariT === null && kebutuhanHarian
                ? 'Kebutuhan harian teoretis'
                : kebutuhanHarian || (adaLaporan ? `Laporan: ${angkaDesimal.format(Number(keb.kebutuhan_laporan))}` : '');
            if (kebutuhanHarian) ringkas = `kebutuhan harian ${kebutuhanHarian}, ${ringkas}`;
        } else if (indikatorAktif === 'laporan') {
            const lap = w.indikator_laporan ?? {};
            const jml = Number(lap.jumlah_aktif) || 0;
            utamaAngka.append(el('b', '', angka.format(jml)), 'laporan');
            subKanan = jml > 0
                ? `Urgensi: ${lap.urgensi_tertinggi || 'AKTIF'}`
                : 'Belum ada laporan aktif';
            ringkas = `${angka.format(jml)} laporan aktif`;
        } else {
            const angkaHari = teksHari(w.hari);
            const stokAda = adaStok(w);
            if (angkaHari === null) utamaAngka.append('Belum dihitung');
            else if (!stokAda) utamaAngka.append(el('b', '', 'Habis'));
            else utamaAngka.append(el('b', '', angkaHari), 'hari');
            subKanan = teksRekapStok(w);
            ringkas = angkaHari === null ? 'ketahanan belum bisa dihitung' : !stokAda ? 'stok habis' : `stok cukup ${angkaHari} hari`;
        }

        kanan.append(utamaAngka);
        if (subKanan) {
            const sub = el('span', 'wil-row-sub', subKanan);
            if (indikatorAktif === 'kebutuhan') sub.classList.add('wil-row-rekap-kebutuhan');
            kanan.append(sub);
        }

        tombol.append(utama, kanan);
        tombol.setAttribute('aria-label', `${w.nama}, ${labelStatusUntuk(statusW, indikatorAktif)}, ${ringkas}`);
        tombol.addEventListener('click', () => pilih(w.id));
        li.append(tombol);
        baris.set(w.id, li);
        return li;
    }

    function terapkanFilter() {
        const unit = LEVEL_UNIT[payloadAktif?.level ?? 3] ?? 'wilayah';
        const kata = cari.value.trim().toLocaleLowerCase('id');
        let tampil = 0;
        urut.forEach((w) => {
            const statusW = statusWilayahUntuk(w, indikatorAktif);
            const cocok = (filter === 'semua' || statusW === filter)
                && (!hanyaBelumTercakup || Boolean(w.belum_tercakup))
                && (!kata || w.nama.toLocaleLowerCase('id').includes(kata));
            const li = baris.get(w.id);
            if (li) li.hidden = !cocok;
            const lapis = penanda.get(w.id);
            if (lapis && grupLapisan) {
                if (cocok && !grupLapisan.hasLayer(lapis)) lapis.addTo(grupLapisan);
                if (!cocok && grupLapisan.hasLayer(lapis)) lapis.removeFrom(grupLapisan);
            }
            if (cocok) tampil += 1;
        });
        document.querySelectorAll('[data-bar]').forEach((seg) => seg.classList.toggle('is-redup', filter !== 'semua' && seg.dataset.bar !== filter));
        if (data.length) {
            kosong.hidden = tampil > 0;
            document.getElementById('peta-kosong-judul').textContent = `Tidak ada ${unit} yang cocok`;
            document.getElementById('peta-kosong-teks').textContent = filter === 'semua'
                ? `Coba nama lain. Daftar hanya memuat ${unit} yang tercatat di level ini.`
                : 'Coba nama lain, atau pilih status Semua.';
        }
    }

    function perbaruiLegendaIndikator() {
        const cfg = KONFIG_INDIKATOR[indikatorAktif] ?? KONFIG_INDIKATOR.stok;
        if (judulIndikatorEl) judulIndikatorEl.textContent = cfg.judul;
        if (sebaranJudulEl) sebaranJudulEl.textContent = cfg.sebaranJudul;

        STATUS_VALID.forEach((st) => {
            const lbl = document.querySelector(`[data-legend-label="${st}"]`);
            if (lbl) lbl.textContent = cfg.label[st];
            const hnt = document.querySelector(`[data-legend-hint="${st}"]`);
            if (hnt) hnt.textContent = cfg.hint[st];
        });

        tombolIndikator.forEach((btn) => {
            btn.setAttribute('aria-pressed', String(btn.dataset.indikator === indikatorAktif));
        });
    }

    function urutkanDaftarSesuaiIndikator(daftarData) {
        const skorStatus = { kritis: 0, waspada: 1, aman: 2, netral: 3 };
        if (indikatorAktif === 'kebutuhan') {
            return [...daftarData].sort((a, b) => {
                const ha = a.indikator_kebutuhan?.hari_teoretis ?? Infinity;
                const hb = b.indikator_kebutuhan?.hari_teoretis ?? Infinity;
                return (ha - hb)
                    || ((skorStatus[statusWilayahUntuk(a, 'kebutuhan')] ?? 3) - (skorStatus[statusWilayahUntuk(b, 'kebutuhan')] ?? 3))
                    || a.nama.localeCompare(b.nama, 'id');
            });
        }
        if (indikatorAktif === 'laporan') {
            return [...daftarData].sort((a, b) => {
                const sa = skorStatus[statusWilayahUntuk(a, 'laporan')] ?? 3;
                const sb = skorStatus[statusWilayahUntuk(b, 'laporan')] ?? 3;
                const ja = Number(b.indikator_laporan?.jumlah_aktif) || 0;
                const jb = Number(a.indikator_laporan?.jumlah_aktif) || 0;
                return (sa - sb) || (ja - jb) || a.nama.localeCompare(b.nama, 'id');
            });
        }
        return [...daftarData].sort((a, b) => (a.hari ?? Infinity) - (b.hari ?? Infinity) || a.nama.localeCompare(b.nama, 'id'));
    }

    function segarkanTampilanIndikator() {
        const cfg = KONFIG_INDIKATOR[indikatorAktif] ?? KONFIG_INDIKATOR.stok;
        const level = payloadAktif?.level ?? 3;
        const unit = LEVEL_UNIT[level] ?? 'wilayah';

        perbaruiLegendaIndikator();

        const jumlah = { semua: data.length, kritis: 0, waspada: 0, aman: 0, netral: 0 };
        data.forEach((w) => {
            const st = statusWilayahUntuk(w, indikatorAktif);
            jumlah[st] = (jumlah[st] ?? 0) + 1;
        });
        document.querySelectorAll('[data-count]').forEach((node) => { node.textContent = angka.format(jumlah[node.dataset.count] ?? 0); });
        const sebaranBar = document.getElementById('sebaran-bar');
        document.querySelectorAll('[data-bar]').forEach((seg) => {
            seg.style.setProperty('--n', jumlah[seg.dataset.bar] ?? 0);
            seg.hidden = !jumlah[seg.dataset.bar];
        });
        const catatanNetral = document.getElementById('sebaran-netral');
        if (catatanNetral) {
            if (jumlah.netral) {
                catatanNetral.textContent = cfg.catatanNetral(jumlah.netral, unit, payloadAktif?.periode_riwayat_hari);
                catatanNetral.hidden = false;
            } else {
                catatanNetral.hidden = true;
            }
        }

        if (cakupanEl && data.length) {
            if (simulasi) {
                const kota = [...new Set(data.map((w) => w.kota).filter(Boolean))];
                cakupanEl.textContent = `${angka.format(data.length)} kecamatan${kota.length === 1 ? ` di ${kota[0]}` : ''}. ${cfg.deskripsiUrut}`;
            } else {
                const indukNama = payloadAktif?.induk?.nama;
                cakupanEl.textContent = `${angka.format(data.length)} ${unit}${indukNama ? ` di ${indukNama}` : ''}. ${cfg.deskripsiUrut}${petunjukBuka()}`;
            }
        }

        baris.clear();
        urut = urutkanDaftarSesuaiIndikator(data);
        daftar.replaceChildren(...urut.map(buatBaris));
        if (terpilih) {
            baris.get(terpilih)?.querySelector('.wil-row')?.setAttribute('aria-current', 'true');
        }

        if (sebaranBar) sebaranBar.hidden = !data.length;

        // Perbarui warna & tooltip poligon/titik wilayah serta marker desa sesuai indikator aktif.
        data.forEach((w) => {
            const lapis = penanda.get(w.id);
            if (!lapis) return;
            const statusW = statusWilayahUntuk(w, indikatorAktif);
            lapis.setStyle(gayaLapisan(w, terpilih === w.id));
            const hintBelum = w.belum_tercakup ? ' · belum tercakup gudang' : '';
            const hintDrill = w.bisa_drill_down ? ' (klik ganda untuk buka)' : '';
            lapis.setTooltipContent?.(`${w.nama}, ${labelStatusUntuk(statusW, indikatorAktif)}${hintBelum}${hintDrill}`);
        });

        gambarDesa(peta, L, daftarDesaAktif);
        terapkanFilter();

        if (terpilih) {
            const wTerpilih = data.find((x) => x.id === terpilih);
            if (wTerpilih) isiDetail(wTerpilih);
        }
    }

    tombolIndikator.forEach((tombol) => {
        tombol.addEventListener('click', () => {
            const pilihanBaru = tombol.dataset.indikator;
            if (!INDIKATOR_VALID.includes(pilihanBaru) || pilihanBaru === indikatorAktif) return;
            indikatorAktif = pilihanBaru;
            filter = 'semua';
            tombolFilter.forEach((t) => t.setAttribute('aria-pressed', String(t.dataset.filter === 'semua')));
            segarkanTampilanIndikator();
        });
    });

    tombolFilter.forEach((tombol) => {
        tombol.addEventListener('click', () => {
            filter = tombol.dataset.filter;
            tombolFilter.forEach((t) => t.setAttribute('aria-pressed', String(t === tombol)));
            terapkanFilter();
        });
    });
    cari.addEventListener('input', terapkanFilter);

    komoditasSelect?.addEventListener('change', () => {
        komoditasAktif = komoditasSelect.value;
        if (!simulasi) {
            bukaLevel(payloadAktif?.level ?? 1, payloadAktif?.kode_induk ?? null, komoditasAktif);
        }
    });

    toggleGudang?.addEventListener('change', () => {
        tampilkanGudang = toggleGudang.checked;
        gambarGudang(peta, L, payloadAktif);
    });

    toggleDesa?.addEventListener('change', () => {
        tampilkanDesa = toggleDesa.checked;
        gambarDesa(peta, L, daftarDesaAktif);
    });

    kecamatanSelect?.addEventListener('change', () => {
        kecamatanFilterDesa = kecamatanSelect.value;
        muatMarkerDesa(renderToken, { fokus: kecamatanFilterDesa !== '' });
    });

    toggleBelumTercakup?.addEventListener('click', () => {
        hanyaBelumTercakup = !hanyaBelumTercakup;
        toggleBelumTercakup.setAttribute('aria-pressed', String(hanyaBelumTercakup));
        terapkanFilter();
    });

    function renderBreadcrumbs(payload) {
        if (!breadcrumbNav) return;
        const crumbs = payload?.breadcrumbs ?? [];
        if (simulasi || !crumbs.length) {
            breadcrumbNav.hidden = true;
            breadcrumbNav.replaceChildren();
            return;
        }

        const frag = document.createDocumentFragment();
        crumbs.forEach((c, idx) => {
            if (idx > 0) frag.append(el('span', 'atlas-crumb-sep', '/'));
            const terakhir = idx === crumbs.length - 1;
            if (terakhir) {
                const span = el('span', 'atlas-crumb-current', c.nama);
                span.setAttribute('aria-current', 'page');
                frag.append(span);
            } else {
                const btn = el('button', 'atlas-crumb-btn', c.nama);
                btn.type = 'button';
                btn.addEventListener('click', () => bukaLevel(c.level, c.kode ?? null, komoditasAktif));
                frag.append(btn);
            }
        });
        breadcrumbNav.replaceChildren(frag);
        breadcrumbNav.hidden = false;
    }

    function renderFilterKomoditas(payload) {
        if (!komoditasWrap || !komoditasSelect) return;
        const daftarK = payload?.daftar_komoditas ?? [];
        if (simulasi || !daftarK.length) {
            komoditasWrap.hidden = true;
            return;
        }
        const opsi = [new Option('Semua komoditas', '')];
        daftarK.forEach((k) => {
            opsi.push(new Option(k.nama, String(k.id)));
        });
        komoditasSelect.replaceChildren(...opsi);
        komoditasSelect.value = komoditasAktif;
        komoditasWrap.hidden = false;
    }

    function isiDetail(w) {
        const unit = LEVEL_UNIT[w.level ?? payloadAktif?.level ?? 3] ?? 'wilayah';
        const bagian = (nama) => detail.querySelector(`[data-detail="${nama}"]`);
        const statusAktif = statusWilayahUntuk(w, indikatorAktif);
        bagian('nama').textContent = w.nama;
        bagian('lokasi').textContent = w.kota ?? '';
        bagian('figure').dataset.status = statusAktif;
        bagian('badge').replaceChildren(badge(statusAktif, indikatorAktif));

        const nilai = bagian('hari');
        if (indikatorAktif === 'kebutuhan') {
            const keb = w.indikator_kebutuhan ?? {};
            const hariT = teksHari(keb.hari_teoretis ?? null);
            const kebutuhanHarian = teksRekapKebutuhan(w);
            if (hariT === null) {
                bagian('hari-label').textContent = 'Kebutuhan harian teoretis';
                nilai.replaceChildren(kebutuhanHarian || 'Belum dihitung');
                nilai.style.fontSize = 'var(--font-size-xl)';
            } else {
                bagian('hari-label').textContent = 'Ketahanan terhadap kebutuhan harian';
                nilai.style.fontSize = '';
                nilai.replaceChildren(hariT, el('small', '', 'hari'));
            }
            bagian('stok').textContent = hariT === null
                ? 'Estimasi ketahanan belum tersedia'
                : (kebutuhanHarian ? `Kebutuhan ${kebutuhanHarian}` : '');
            bagian('diperbarui').textContent = Number(keb.kebutuhan_laporan) > 0
                ? `Laporan: ${angkaDesimal.format(Number(keb.kebutuhan_laporan))}`
                : '';
        } else if (indikatorAktif === 'laporan') {
            const lap = w.indikator_laporan ?? {};
            const jml = Number(lap.jumlah_aktif) || 0;
            bagian('hari-label').textContent = 'Laporan kebutuhan aktif';
            nilai.style.fontSize = '';
            nilai.replaceChildren(angka.format(jml), el('small', '', 'laporan'));
            bagian('stok').textContent = jml > 0
                ? `Urgensi tertinggi: ${lap.urgensi_tertinggi || 'AKTIF'}`
                : 'Belum ada laporan kebutuhan aktif';
            bagian('diperbarui').textContent = Number(lap.jumlah_kritis) > 0
                ? `${angka.format(Number(lap.jumlah_kritis))} darurat/tinggi`
                : '';
        } else {
            const angkaHari = teksHari(w.hari);
            const stokAda = adaStok(w);
            if (angkaHari === null) {
                bagian('hari-label').textContent = 'Ketahanan stok';
                nilai.replaceChildren('Belum bisa dihitung');
                nilai.style.fontSize = 'var(--font-size-xl)';
            } else {
                bagian('hari-label').textContent = !stokAda ? 'Stok gudang' : 'Perkiraan stok habis dalam';
                nilai.style.fontSize = '';
                if (!stokAda) nilai.replaceChildren('Habis');
                else nilai.replaceChildren(angkaHari, el('small', '', 'hari'));
            }
            bagian('stok').textContent = `${teksRekapStok(w)} tersedia`;
            bagian('diperbarui').textContent = w.diperbarui ? `Diperbarui ${tanggal.format(new Date(w.diperbarui))}` : '';
        }

        if (drillWrap && drillBtn && drillLabel) {
            if (!simulasi && w.bisa_drill_down) {
                const anakUnit = LEVEL_UNIT[(w.level ?? 1) + 1] ?? 'wilayah';
                drillLabel.textContent = `Buka ${angka.format(w.jumlah_anak)} ${anakUnit}`;
                drillBtn.onclick = () => bukaLevel((w.level ?? 1) + 1, w.kode_wilayah, komoditasAktif);
                drillWrap.hidden = false;
            } else {
                drillWrap.hidden = true;
                drillBtn.onclick = null;
            }
        }

        const badan = bagian('komoditas');
        if (w.komoditas.length) {
            badan.replaceChildren(...w.komoditas.map((k) => {
                const hariK = k.hari === null || k.hari === undefined ? null : Number(k.hari);
                const statusK = STATUS_VALID.includes(k.status) ? k.status : statusDariHari(hariK);
                const tr = el('tr');
                const teksK = teksHari(hariK);
                const tdJumlah = el('td');
                tdJumlah.append(document.createTextNode(`${angkaDesimal.format(Number(k.jumlah) || 0)} ${k.satuan}`));
                if (k.penggunaan_harian !== undefined && k.penggunaan_harian !== null) {
                    tdJumlah.append(el('span', 'detail-sub-rate', `Pakai ${angkaDesimal.format(Number(k.penggunaan_harian) || 0)} ${k.satuan}/hari`));
                }
                const teksEstimasi = teksK === null ? 'belum dihitung' : (Number(k.jumlah) <= 0 ? 'Habis' : `${teksK} hari`);
                tr.append(
                    el('td', '', k.nama),
                    tdJumlah,
                    el('td', `is-${statusK}`, teksEstimasi),
                );
                return tr;
            }));
        } else {
            const tr = el('tr');
            const td = el('td', 'detail-kosong', `Belum ada stok tercatat di gudang ${unit} ini.`);
            td.colSpan = 3;
            tr.append(td);
            badan.replaceChildren(tr);
        }

        const teoretisSection = document.getElementById('detail-teoretis-section');
        const teoretisNote = bagian('teoretis-note');
        const teoretisTable = document.getElementById('detail-teoretis-table');
        const teoretisBody = bagian('teoretis-komoditas');
        const teoretisKosong = bagian('teoretis-kosong');
        if (teoretisSection && teoretisNote && teoretisTable && teoretisBody && teoretisKosong) {
            const skenario = w.skenario_teoretis;
            if (skenario) {
                teoretisSection.hidden = false;
                const infoPenduduk = skenario.jumlah_penduduk
                    ? `Penduduk ${angka.format(skenario.jumlah_penduduk)} jiwa × kebutuhan per kapita harian. Stok gudang dibagi menurut penduduk semua wilayah yang dilayaninya. Hitungan ini mengandaikan seluruh penduduk hanya mengandalkan stok gudang yang tercatat.`
                    : (skenario.keterangan || 'Dihitung dari jumlah penduduk × kebutuhan per kapita harian.');
                teoretisNote.textContent = infoPenduduk;

                const daftarTeoretis = Array.isArray(skenario.komoditas) ? skenario.komoditas : [];
                if (daftarTeoretis.length) {
                    teoretisTable.hidden = false;
                    teoretisKosong.hidden = true;
                    teoretisBody.replaceChildren(...daftarTeoretis.map((t) => {
                        const tr = el('tr');
                        if (!t.tersedia) {
                            const tdInfo = el('td', 'detail-sub-rate', t.pesan || 'Belum tersedia');
                            tdInfo.colSpan = 2;
                            tr.append(el('td', '', t.nama), tdInfo);
                            return tr;
                        }
                        const hariT = t.hari === null || t.hari === undefined ? null : Number(t.hari);
                        const teksT = teksHari(hariT);
                        const tdKebutuhan = el('td');
                        tdKebutuhan.append(document.createTextNode(`${angkaDesimal.format(Number(t.kebutuhan_harian) || 0)} ${t.satuan}/hari`));
                        const teksEstimasiT = teksT === null ? (t.pesan || 'Belum dihitung') : `${teksT} hari`;
                        const tdEstimasi = el('td', 'is-netral', teksEstimasiT);
                        if (STATUS_VALID.includes(t.status)) {
                            tdEstimasi.append(el('span', 'detail-sub-rate', `${LABEL[t.status]} (teoretis)`));
                        }
                        tr.append(
                            el('td', '', t.nama),
                            tdKebutuhan,
                            tdEstimasi,
                        );
                        return tr;
                    }));
                } else {
                    teoretisTable.hidden = true;
                    teoretisBody.replaceChildren();
                    teoretisKosong.textContent = 'Belum ada komoditas tercatat untuk dihitung pada skenario teoretis.';
                    teoretisKosong.hidden = false;
                }
            } else {
                teoretisSection.hidden = true;
            }
        }

        const gudang = bagian('gudang');
        gudang.replaceChildren(ikon('i-warehouse'), document.createTextNode(w.gudang || 'Belum ada gudang terdaftar'));
        const kelengkapanEl = bagian('kelengkapan');
        if (kelengkapanEl) {
            const kelengkapan = w.kelengkapan_gudang;
            if (kelengkapan && kelengkapan.total > 0) {
                // Centang hanya bila semua gudang sudah punya riwayat lengkap; selebihnya ikon jam yang netral.
                const semuaLengkap = Number(kelengkapan.lengkap) >= Number(kelengkapan.total);
                kelengkapanEl.classList.toggle('is-sebagian', !semuaLengkap);
                kelengkapanEl.replaceChildren(ikon(semuaLengkap ? 'i-check' : 'i-clock'), document.createTextNode(kelengkapan.teks));
                kelengkapanEl.hidden = false;
            } else {
                kelengkapanEl.classList.remove('is-sebagian');
                kelengkapanEl.replaceChildren();
                kelengkapanEl.hidden = true;
            }
        }

        const jenisIkon = { masuk: 'i-arrow-in', keluar: 'i-arrow-out', rusak: 'i-alert' };
        const catatan = bagian('aktivitas');
        if (w.aktivitas.length) {
            catatan.replaceChildren(...w.aktivitas.map((a) => {
                const li = el('li', `is-${a.jenis}`);
                li.append(ikon(jenisIkon[a.jenis] ?? 'i-history'), el('p', 'ledger-text', a.judul), el('p', 'ledger-time', tanggal.format(new Date(a.waktu))));
                return li;
            }));
        } else {
            catatan.replaceChildren(el('li', 'ledger-kosong', 'Belum ada mutasi tercatat.'));
        }
    }

    function pilih(id, { dariPeta = false, tanpaFly = false } = {}) {
        const w = data.find((x) => x.id === id);
        if (!w) return;

        if (terpilih) {
            baris.get(terpilih)?.querySelector('.wil-row')?.removeAttribute('aria-current');
            tandai(terpilih, false);
        }
        terpilih = id;
        const tombol = baris.get(id)?.querySelector('.wil-row');
        tombol?.setAttribute('aria-current', 'true');
        if (dariPeta && desktop.matches) tombol?.scrollIntoView({ block: 'nearest' });

        tandai(id, true);
        if (peta && !tanpaFly && penanda.has(id)) {
            const lapis = penanda.get(id);
            const sisiKanan = desktop.matches ? detail.offsetWidth || 380 : 0;
            const bawah = desktop.matches ? 0 : Math.round(window.innerHeight * 0.4);
            const opsiFly = {
                paddingTopLeft: [40, 40],
                paddingBottomRight: [sisiKanan + 40, bawah + 40],
                maxZoom: (w.level ?? 3) === 1 ? 8 : (w.level ?? 3) === 2 ? 11 : 14,
                duration: 0.45,
            };
            if (typeof lapis.getBounds === 'function') {
                const bounds = lapis.getBounds();
                if (bounds?.isValid()) peta.flyToBounds(bounds, opsiFly);
            } else if (Number.isFinite(w.lat) && Number.isFinite(w.lng)) {
                peta.flyToBounds(L.latLng(w.lat, w.lng).toBounds(1600), opsiFly);
            }
        }

        isiDetail(w);
        detail.hidden = false;
        detail.scrollTop = 0;
    }

    function tutupDetail() {
        detail.hidden = true;
        if (terpilih) {
            const tombol = baris.get(terpilih)?.querySelector('.wil-row');
            tombol?.removeAttribute('aria-current');
            tandai(terpilih, false);
            tombol?.focus({ preventScroll: !desktop.matches });
        }
        terpilih = null;
    }

    document.getElementById('peta-tutup').addEventListener('click', tutupDetail);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !detail.hidden) tutupDetail();
    });

    async function terapkanPayload(payload) {
        renderToken += 1;
        const tokenIni = renderToken;
        payloadAktif = payload;
        data = (payload?.wilayah ?? []).map(rapikan);
        terpilih = null;
        detail.hidden = true;
        baris.clear();

        const level = payload?.level ?? 3;
        const unit = LEVEL_UNIT[level] ?? 'wilayah';
        if (levelLabel) levelLabel.textContent = `per ${unit}`;
        if (cariLabel) cariLabel.textContent = `Cari ${unit}`;
        if (cari) {
            cari.placeholder = `Cari ${unit}`;
            cari.value = '';
        }
        daftar?.setAttribute('aria-label', `Daftar ${unit}, urut dari stok paling cepat habis`);

        renderBreadcrumbs(payload);
        renderFilterKomoditas(payload);
        perbaruiLegendaIndikator();

        const cfg = KONFIG_INDIKATOR[indikatorAktif] ?? KONFIG_INDIKATOR.stok;

        // Ringkasan: jumlah per status untuk filter, bar sebaran, dan kalimat cakupan.
        const jumlah = { semua: data.length, kritis: 0, waspada: 0, aman: 0, netral: 0 };
        data.forEach((w) => {
            const st = statusWilayahUntuk(w, indikatorAktif);
            jumlah[st] = (jumlah[st] ?? 0) + 1;
        });
        document.querySelectorAll('[data-count]').forEach((node) => { node.textContent = angka.format(jumlah[node.dataset.count] ?? 0); });
        const sebaranBar = document.getElementById('sebaran-bar');
        document.querySelectorAll('[data-bar]').forEach((seg) => {
            seg.style.setProperty('--n', jumlah[seg.dataset.bar] ?? 0);
            seg.hidden = !jumlah[seg.dataset.bar];
        });
        const catatanNetral = document.getElementById('sebaran-netral');
        if (catatanNetral) {
            if (jumlah.netral) {
                catatanNetral.textContent = cfg.catatanNetral(jumlah.netral, unit, payload?.periode_riwayat_hari);
                catatanNetral.hidden = false;
            } else {
                catatanNetral.hidden = true;
            }
        }

        if (cakupanEl) {
            if (simulasi) {
                const kota = [...new Set(data.map((w) => w.kota).filter(Boolean))];
                if (data.length) {
                    cakupanEl.textContent = `${angka.format(data.length)} kecamatan${kota.length === 1 ? ` di ${kota[0]}` : ''}. ${cfg.deskripsiUrut}`;
                }
            } else if (data.length) {
                const indukNama = payload?.induk?.nama;
                cakupanEl.textContent = `${angka.format(data.length)} ${unit}${indukNama ? ` di ${indukNama}` : ''}. ${cfg.deskripsiUrut}${petunjukBuka()}`;
            } else {
                cakupanEl.textContent = `Belum ada data ${unit} pada cakupan ini.`;
            }
        }

        urut = urutkanDaftarSesuaiIndikator(data);
        daftar.replaceChildren(...urut.map(buatBaris));

        const kosongSemua = !data.length;
        tombolFilter.forEach((t) => { t.disabled = kosongSemua; });
        if (cari) cari.disabled = kosongSemua;
        if (sebaranBar) sebaranBar.hidden = kosongSemua;
        if (kosongSemua) {
            document.getElementById('peta-kosong-judul').textContent = `Belum ada data ${unit}`;
            document.getElementById('peta-kosong-teks').textContent = 'Status muncul setelah gudang di wilayah ini mulai mencatat stok.';
            kosong.hidden = false;
        } else {
            kosong.hidden = true;
        }

        filter = 'semua';
        hanyaBelumTercakup = false;
        tombolFilter.forEach((t) => t.setAttribute('aria-pressed', String(t.dataset.filter === 'semua')));
        if (toggleBelumTercakup) toggleBelumTercakup.setAttribute('aria-pressed', 'false');

        // PSKE-145: Perbarui ringkasan jumlah gudang dan wilayah belum tercakup
        const daftarGudang = Array.isArray(payload?.gudang) ? payload.gudang : [];
        const jmlBelumTercakup = data.filter((w) => w.belum_tercakup).length;
        if (lapisanWrap) {
            if (!simulasi && (daftarGudang.length > 0 || jmlBelumTercakup > 0)) {
                const teksJumlahGudang = angka.format(daftarGudang.length);
                const teksBelumTercakup = angka.format(jmlBelumTercakup);
                if (jumlahGudangPetaEl) jumlahGudangPetaEl.textContent = teksJumlahGudang;
                if (toggleGudang) toggleGudang.setAttribute('aria-label', `Gudang & radius ${teksJumlahGudang}`);
                if (jumlahBelumTercakupEl) jumlahBelumTercakupEl.textContent = teksBelumTercakup;
                if (toggleBelumTercakup) {
                    toggleBelumTercakup.disabled = jmlBelumTercakup === 0;
                    toggleBelumTercakup.setAttribute('aria-label', `Belum tercakup ${teksBelumTercakup}`);
                }
                lapisanWrap.hidden = false;
            } else {
                lapisanWrap.hidden = true;
            }
        }

        await gambarWilayah(peta, L, payload, tokenIni);
        if (tokenIni !== renderToken) return;
        gambarGudang(peta, L, payload);
        kecamatanFilterDesa = '';
        await muatMarkerDesa(tokenIni);
        if (tokenIni !== renderToken) return;

        // Di desktop, wilayah paling kritis langsung tampil di panel detail tanpa menggeser bingkai level.
        if (desktop.matches && urut.length) pilih(urut[0].id, { tanpaFly: true });
    }

    // Hanya permintaan terakhir yang boleh mengubah peta; jawaban lama yang datang terlambat diabaikan.
    let nomorPermintaan = 0;

    function gagalMuat() {
        komoditasAktif = payloadAktif?.komoditas_id ? String(payloadAktif.komoditas_id) : '';
        if (komoditasSelect) komoditasSelect.value = komoditasAktif;
        if (cakupanEl) cakupanEl.textContent = 'Data wilayah belum bisa dimuat. Tunggu sebentar, lalu coba lagi.';
    }

    async function bukaLevel(level, kodeInduk = null, komoditasId = '') {
        if (simulasi) return;
        const nomor = ++nomorPermintaan;
        const kunci = `${level}:${kodeInduk ?? ''}:${komoditasId ?? ''}`;
        if (cacheApi.has(kunci)) {
            await terapkanPayload(cacheApi.get(kunci));
            return;
        }

        const params = new URLSearchParams({ level: String(level) });
        if (kodeInduk) params.set('kode_induk', kodeInduk);
        if (komoditasId) params.set('komoditas_id', String(komoditasId));

        try {
            const res = await fetch(`/api/peta?${params.toString()}`, { headers: { Accept: 'application/json' } });
            if (nomor !== nomorPermintaan) return;
            if (!res.ok) {
                gagalMuat();
                return;
            }
            const payload = await res.json();
            cacheApi.set(kunci, payload);
            if (nomor !== nomorPermintaan) return;
            await terapkanPayload(payload);
        } catch {
            // Tampilan level sebelumnya tetap aktif, tetapi pengguna diberi tahu.
            if (nomor === nomorPermintaan) gagalMuat();
        }
    }

    await terapkanPayload(awal.payload);
}

mulai();
