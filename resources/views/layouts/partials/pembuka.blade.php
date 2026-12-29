{{-- Animasi logo sekitar 2 detik saat beranda dibuka dari luar situs.
     Hanya tampil kalau skrip di bawah memasang kelas "pakai-pembuka", jadi tanpa JavaScript beranda langsung terbuka. --}}
<div class="pembuka" id="pembuka" aria-hidden="true">
    <div class="pembuka-logo">
        {{-- Ikon "plant" dari Phosphor Icons (lisensi MIT), logo Kawan Pangan sejak prototipe. --}}
        <svg class="pembuka-tunas" viewBox="0 0 1024 1024" fill="currentColor"><path transform="matrix(1 0 0 -1 0 960)" d="M990.52 768.44c-0.975 16.205-13.875 29.105-29.991 30.076l-0.089 0.004c-207.040 12-373.28-50.96-444.72-168.88-47.2-77.96-47.12-172.64-0.64-262.96-25.504-30.201-45.026-66.346-56.196-105.991l-0.484-2.009-65.080 65.32c31.28 65.32 30.080 133.4-4 189.96-52.8 87.16-174.68 133.88-326 125-16.205-0.975-29.105-13.875-30.076-29.991l-0.004-0.089c-8.92-151.32 37.84-273.2 125-326 27.198-16.871 60.19-26.873 95.518-26.88h0.002c34.406 0.437 66.767 8.765 95.491 23.252l-1.251-0.572 100-100v-114.68c0-17.673 14.327-32 32-32s32 14.327 32 32v0 117.96c-0.001 0.185-0.001 0.403-0.001 0.622 0 52.96 18.508 101.598 49.409 139.797l-0.328-0.419c38.652-20.613 84.434-32.972 133.044-33.598l0.196-0.002c0.233-0.001 0.51-0.001 0.786-0.001 46.78 0 90.481 13.186 127.587 36.045l-1.053-0.604c117.92 71.36 181.040 237.6 168.88 444.64zM191.24 337.6c-61.36 37.16-96.080 125.12-95.24 238.4 113.28 0.96 201.24-33.88 238.4-95.24 19.4-32 22.56-69.32 9.84-107.76l-97.64 97.64c-5.727 5.449-13.492 8.801-22.041 8.801-17.673 0-32-14.327-32-32 0-8.548 3.352-16.314 8.813-22.054l97.627-97.627c-38.44-12.72-75.72-9.56-107.76 9.84zM788.48 378.48c-53.6-32.44-116.6-34.92-180.6-8l214.76 214.8c5.449 5.727 8.801 13.492 8.801 22.041 0 17.673-14.327 32-32 32-8.548 0-16.314-3.352-22.054-8.813l0.013 0.013-214.8-214.52c-27.040 64-24.6 127.040 8 180.6 55.76 92 188 143.28 357.32 139.32 3.84-169.28-47.36-301.68-139.44-357.44z"/></svg>
        <div>
            <p class="pembuka-nama">Kawan Pangan</p>
            <p class="pembuka-slogan">Pangan untuk kita semua</p>
        </div>
    </div>
</div>
<script>
    (function () {
        var pembuka = document.getElementById('pembuka');
        var navigasi = performance.getEntriesByType('navigation')[0];
        var dariLuar = document.referrer.indexOf(location.origin + '/') !== 0;
        var kurangiGerak = matchMedia('(prefers-reduced-motion: reduce)').matches;

        // Pindah dari halaman lain di situs ini, muat ulang, dan tombol kembali tidak memutar animasi lagi.
        if (!dariLuar || kurangiGerak || (navigasi && navigasi.type !== 'navigate')) {
            pembuka.remove();
            return;
        }

        function tutup() {
            pembuka.remove();
            document.removeEventListener('keydown', tutup);
        }
        function mulai() {
            document.documentElement.classList.add('pakai-pembuka');
        }

        pembuka.addEventListener('animationend', function (e) {
            if (e.target === pembuka) tutup();
        });
        pembuka.addEventListener('click', tutup);
        document.addEventListener('keydown', tutup);

        // Chrome bisa menyiapkan halaman sebelum Enter ditekan. Animasi baru mulai saat halaman benar-benar dibuka.
        if (document.prerendering) document.addEventListener('prerenderingchange', mulai, { once: true });
        else mulai();
    })();
</script>
