# Data GeoJSON Batas Wilayah Peta Choropleth (PSKE-69)

Direktori ini menyimpan berkas poligon batas administrasi Indonesia per level untuk peta choropleth *drill-down* (`PBI-15`), dengan penyederhanaan (*simplification*) agar muatan berkas tetap ringan saat dimuat per level di peramban.

## Struktur Berkas & Pemetaan Data

- `provinsi.json` — Batas **38 provinsi** (`properties.kode_wilayah` format Kemendagri `PP`, misalnya `"32"`).
- `kabupaten/{kode_prov}.json` — Batas **kabupaten/kota** per provinsi (34 berkas, `properties.kode_wilayah` format `PP.KK`, misalnya `"32.04"`), dimuat saat level provinsi dibuka (`PSKE-70`).
- `kecamatan/{kode_kab}.json` — Batas **kecamatan** yang dipecah per kode kabupaten/kota (483 berkas, 6.679 poligon kecamatan, membawa `kode_kab`, `kode_bps` dari atribut `CC_3`, dan `nama`), dimuat saat level kabupaten/kota dibuka dan dipetakan melalui kode atau pencocokan nama yang dinormalisasi di dalam berkas kabupaten terkait.
- `indonesia.json` — Garis daratan Indonesia untuk mengunci batas tampilan dan masker luar Indonesia di beranda.

Bila berkas GeoJSON poligon untuk wilayah tertentu belum tersedia, peta otomatis menampilkan titik status (`circleMarker`) berdasarkan koordinat `lat`/`lng` wilayah agar navigasi tetap berfungsi.

## Garis daratan Indonesia (`indonesia.json`)

Dipakai beranda untuk mengunci peta ke Indonesia: area di luar daratan ditutup masker warna latar dan peta tidak bisa digeser atau di-zoom out sampai negara lain. Dibuat dari GeoJSON kecamatan GADM 4.1 (`Indonesia_subdistricts.geojson`, dari Hafizh) yang digabung per daratan, celah antar-kecamatan ditutup, lalu disederhanakan dengan toleransi 0,01 derajat (353 pulau, sekitar 140 KB). Pulau yang sangat kecil (< 0,0004 derajat persegi) tidak ikut.

## Sumber Data & Lisensi (Referensi Laporan)

| Cakupan Level | Berkas | Sumber Data | Lisensi & Ketentuan Penggunaan |
| :--- | :--- | :--- | :--- |
| Provinsi & Kabupaten/Kota | `provinsi.json`, `kabupaten/{kode_prov}.json` | Repositori [`ardian28/GeoJson-Indonesia-38-Provinsi`](https://github.com/ardian28/GeoJson-Indonesia-38-Provinsi) — data spasial hulu bersumber dari **Badan Informasi Geospasial (`geoservice.big.go.id`)** | **MIT License** (*Copyright (c) 2024 Ardian Saputra Hasibuan*). Diizinkan untuk digunakan, disederhanakan (pembulatan koordinat 4 desimal), dipecah per provinsi, serta didistribusikan ulang selama menyertakan pemberitahuan hak cipta dan izin MIT di atas. |
| Kecamatan & Masker Daratan Indonesia | `kecamatan/{kode_kab}.json`, `indonesia.json` | Dataset **GADM 4.1 (Database of Global Administrative Areas)** batas administratif Level 3 Indonesia (`GID_0="IDN"`, atribut `GID_3`, `NAME_1..3`, `CC_3` BPS, `TYPE_3="Kecamatan"`), diekstrak dari berkas mentah lokal `Indonesia_subdistricts.geojson` | **GADM License** ([gadm.org/license.html](https://gadm.org/license.html)) — tersedia gratis untuk keperluan **akademik dan non-komersial** (proyek perkuliahan PPL SI4809 Telkom University & penelitian). Redistribusi bebas di luar keperluan akademik maupun penggunaan komersial **tidak diperbolehkan tanpa izin terlebih dahulu dari pihak GADM**. |

### Catatan Atribusi & Transparansi Akademik

1. **MIT Notice (Layer Provinsi & Kabupaten/Kota):**
   > Data batas provinsi dan kabupaten/kota disadur dan disederhanakan dari `ardian28/GeoJson-Indonesia-38-Provinsi` (berdasarkan shapefile Badan Informasi Geospasial / `geoservice.big.go.id`) di bawah lisensi **MIT License**.
2. **Catatan GADM 4.1 (Layer Kecamatan & Garis Daratan Indonesia):**
   > Data poligon kecamatan dan garis daratan `indonesia.json` bersumber dari dataset **GADM 4.1** untuk keperluan visualisasi akademik non-komersial. Apabila aplikasi kelak digunakan di lingkungan produksi komersial atau didistribusikan ulang secara publik di luar proyek akademik, layer turunan GADM disarankan diganti menggunakan data berlisensi terbuka penuh (misalnya turunan resmi BIG / `ardian28/GeoJson-Indonesia-38-Provinsi`).
