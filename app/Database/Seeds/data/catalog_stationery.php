<?php

/**
 * Stationery (ATK) for CatalogStationerySeeder: category code => list of items.
 * Item: [title, unit code, price incl. PPN (indicative 2026), description, variants [name => price]].
 * Prices are indicative: the products are loaded inactive and switched on after staff checked the price.
 */
return [
    'STATIONERY' => [
        ['kertas hvs', 'REAM', 0, 'Kertas HVS, isi 500 lembar.', ['A4 70 g' => 55000, 'A4 80 g' => 62000, 'F4 70 g' => 62000, 'F4 80 g' => 70000]],
        ['pulpen', 'DOZEN', 0, 'Pulpen gel / ballpoint.', ['hitam' => 30000, 'biru' => 30000, 'merah' => 30000]],
        ['pensil 2b', 'DOZEN', 45000, 'Pensil 2B untuk ujian.', []],
        ['penghapus pensil', 'BOX', 40000, 'Penghapus putih, isi 30.', []],
        ['rautan pensil', 'BOX', 45000, 'Rautan kecil, isi 24.', []],
        ['spidol whiteboard', 'DOZEN', 0, 'Spidol papan tulis yang bisa diisi ulang.', ['hitam' => 95000, 'biru' => 95000, 'merah' => 95000]],
        ['tinta spidol whiteboard', 'PCS', 25000, 'Tinta isi ulang 100 ml.', []],
        ['spidol permanen', 'DOZEN', 95000, 'Spidol permanen hitam.', []],
        ['stabilo', 'PACK', 45000, 'Highlighter, isi 5 warna.', []],
        ['map plastik kancing', 'DOZEN', 30000, 'Map plastik dengan kancing, folio.', []],
        ['map snelhecter', 'DOZEN', 36000, 'Map snelhecter plastik.', []],
        ['ordner', 'PCS', 0, 'Ordner / binder arsip.', ['folio 5 cm' => 38000, 'folio 7 cm' => 42000]],
        ['box file', 'PCS', 35000, 'Box file plastik folio.', []],
        ['amplop', 'BOX', 0, 'Amplop putih.', ['kecil, isi 100' => 30000, 'sedang, isi 100' => 45000, 'coklat folio, isi 100' => 95000]],
        ['buku tulis', 'PACK', 0, 'Buku tulis, isi 10.', ['38 lembar' => 32000, '58 lembar' => 45000]],
        ['buku folio bergaris', 'PCS', 22000, 'Buku folio 100 lembar.', []],
        ['buku kas', 'PCS', 30000, 'Buku kas folio 100 lembar (BKU).', []],
        ['buku ekspedisi', 'PCS', 15000, 'Buku ekspedisi / agenda surat.', []],
        ['stapler', 'PCS', 0, 'Stapler.', ['no. 10' => 25000, 'HD-50' => 65000]],
        ['isi stapler', 'BOX', 0, 'Isi stapler.', ['no. 10' => 35000, 'no. 3' => 55000]],
        ['paper clip', 'BOX', 15000, 'Paper clip no. 3, isi 10 kotak kecil.', []],
        ['binder clip', 'BOX', 0, 'Binder clip, isi 12.', ['105' => 12000, '200' => 22000, '260' => 35000]],
        ['lem kertas', 'PCS', 8000, 'Lem cair / stick.', []],
        ['gunting', 'PCS', 18000, 'Gunting kertas sedang.', []],
        ['cutter', 'PCS', 0, 'Pisau cutter.', ['kecil' => 8000, 'besar' => 18000]],
        ['penggaris', 'PCS', 0, 'Penggaris plastik / besi.', ['30 cm' => 8000, '50 cm' => 18000]],
        ['correction tape', 'PCS', 15000, 'Pita koreksi.', []],
        ['lakban', 'ROLL', 0, 'Lakban 48 mm.', ['bening' => 15000, 'coklat' => 15000, 'hitam' => 18000]],
        ['double tape', 'ROLL', 12000, 'Double tape 24 mm.', []],
        ['sticky notes', 'PACK', 15000, 'Kertas memo tempel 3 × 3 inci.', []],
        ['kertas karton', 'SHEET', 5000, 'Karton warna / manila.', []],
        ['kertas foto', 'PACK', 45000, 'Kertas foto glossy A4, isi 20.', []],
        ['kertas sertifikat', 'PACK', 45000, 'Kertas piagam / sertifikat A4, isi 10.', []],
        ['tinta printer', 'PCS', 0, 'Tinta isi ulang 70 ml (generic).', ['hitam' => 95000, 'cyan' => 95000, 'magenta' => 95000, 'kuning' => 95000]],
        ['toner printer laser', 'PCS', 650000, 'Toner kompatibel printer laser.', []],
        ['kalkulator', 'PCS', 0, 'Kalkulator meja.', ['12 digit' => 125000]],
        ['papan tulis whiteboard', 'UNIT', 0, 'Whiteboard dengan bingkai aluminium.', ['90 × 120 cm' => 450000, '120 × 240 cm' => 950000]],
        ['penghapus papan tulis', 'PCS', 15000, 'Penghapus whiteboard.', []],
        ['kapur tulis', 'BOX', 15000, 'Kapur tulis putih, isi 50.', []],
        ['flashdisk', 'PCS', 0, 'Flashdisk USB 3.0.', ['32 GB' => 85000, '64 GB' => 125000]],
    ],
];
