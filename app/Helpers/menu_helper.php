<?php

/**
 * Auto-generate URL sesuai modul yang benar.
 * Tidak breaking project lama karena:
 * - Jika URL sudah absolute → langsung dikembalikan
 * - Jika URL cocok modul tertentu → ditambahkan prefix automatically
 */
function menu_url(string $url)
{
    // 1. Jika URL sudah absolute (mengandung http:// atau /), langsung return
    if (strpos($url, 'http') === 0 || strpos($url, '/') === 0) {
        return $url;
    }

    // 2. Mapping prefix berdasarkan modul group
    $prefixMap = [
        // Modul Admin
        'migrate'             => 'admin/',
        'download-db'         => 'admin/',
        'articles'            => 'admin/',
        // 'article-categories'  => 'admin/',
        // 'users'               => 'admin/',
        'settings'            => 'admin/',

        // Modul DTSEN
        'pemeriksaan'        => 'dtsen/',
        'reminder-monitor'   => 'dtsen/',
        'laporan'            => 'dtsen/',
        'monitoring'         => 'dtsen/',
        'pengaturan_wa'      => 'dtsen/',
        // 'dtsen-se'           => 'dtsen/',

        // Modul Verivali
        'verivali'           => '',
        'verivalipbi'        => '',
        'verivalianomali'    => '',

        // Modul Aplikasi lain sesuai kebutuhan
        'usulan-bansos'      => '',
        'users'              => '',
        'settings'           => '',
    ];

    // 3. Jika ditemukan prefix yg cocok → gunakan prefix tersebut
    foreach ($prefixMap as $key => $prefix) {
        if (stripos($url, $key) === 0) {
            return base_url($prefix . $url);
        }
    }

    // 4. Default (compatibility project lama)
    return base_url($url);
}

function menu()
{
    static $menuCache;

    if ($menuCache === null) {
        $db = \Config\Database::connect();
        $menuCache = $db->table('tb_menu')
            ->orderBy('tm_parent_id', 'asc') // 1. Kelompokkan Induk & Anak dulu
            ->orderBy('tm_urutan', 'asc')    // 2. LALU URUTKAN BERDASARKAN ANGKA URUTAN KITA 👈
            ->orderBy('tm_id', 'asc')        // 3. Cadangan jika ada angka urut yang kembar
            ->get()
            ->getResultArray();
    }

    return $menuCache;
}

function menu_child($parent_id)
{
    return array_values(array_filter(menu(), function ($m) use ($parent_id) {
        return $m['tm_parent_id'] == $parent_id;
    }));
}

function menu_child_child($parent_id)
{
    return menu_child($parent_id);
}

function menu_child_child_child($parent_id)
{
    return menu_child($parent_id);
}

function menu_is_active(string $menuUrl)
{
    $menuUrl = trim($menuUrl, " \t\n\r\0\x0B/");
    if ($menuUrl === '' || $menuUrl === '#') {
        return false;
    }

    $request = \Config\Services::request();

    $seg1 = strtolower($request->getUri()->getSegment(1));
    $seg2 = $request->getUri()->getTotalSegments() > 1 ? strtolower($request->getUri()->getSegment(2)) : '';
    $fullPath = trim($seg1 . '/' . $seg2, '/');

    // 1. Exact match untuk format multi-segmen (contoh: bansos/rekapitulasi, pbi/data)
    if ($fullPath === strtolower($menuUrl)) {
        return true;
    }

    // Auto detect modul DTSEN (menggunakan prefix /dtsen/)
    if ($seg1 === 'dtsen') {
        return $seg2 === strtolower($menuUrl);
    }

    // Default untuk project lama
    return $seg1 === strtolower($menuUrl);
}

function menu_is_open(array $children)
{
    foreach ($children as $child) {
        if (menu_is_active($child['tm_url'])) {
            return true;
        }
        $subChildren = menu_child($child['tm_id']);
        if (!empty($subChildren) && menu_is_open($subChildren)) {
            return true;
        }
    }
    return false;
}

function mobile_active_tab(): string
{
    $request = \Config\Services::request();
    $seg1 = strtolower($request->getUri()->getSegment(1) ?? '');
    $seg2 = $request->getUri()->getTotalSegments() > 1 ? strtolower($request->getUri()->getSegment(2) ?? '') : '';

    // 1. Beranda
    if ($seg1 === '' || $seg1 === 'dashboard' || $seg1 === 'pages') {
        return 'beranda';
    }

    // 2. PBI-JKN
    if ($seg1 === 'pbi' || $seg1 === 'verivalipbi') {
        return 'pbi';
    }

    // 3. DTSEN & Kemiskinan
    $dtsenKeywords = [
        'dtsen', 'dtsen-se', 'perlinsos', 'master-kks', 'banpang',
        'reminder-monitor', 'pemeriksaan', 'lansia-jompo', 'exclude', 'analisis-desil',
        'keadaan-rumah', 'kemiskinan'
    ];
    if (in_array($seg1, $dtsenKeywords) || in_array($seg2, $dtsenKeywords)) {
        return 'dtsen';
    }

    // 4. Bansos & VERVAL & Assessment
    $bansosKeywords = [
        'bansos', 'usulan-bansos', 'bansos-kks', 'verivalibnba', 'pdtt',
        'verval', 'bpjstk', 'ppks-pas', 'monev', 'assessment', 'rekapitulasi', 'mapping'
    ];
    if (in_array($seg1, $bansosKeywords) || in_array($seg2, $bansosKeywords)) {
        return 'bansos';
    }

    // 5. Menu & Akun
    $akunKeywords = [
        'profil_user', 'users', 'settings', 'articles', 'dokumentasi', 'profil', 'admin', 'tanda-terima-honor'
    ];
    if (in_array($seg1, $akunKeywords) || in_array($seg2, $akunKeywords)) {
        return 'akun';
    }

    // Fallback dinamis: cocokkan menu aktif di tb_menu lalu telusuri root parent-nya
    $allMenus = menu();
    $menuById = [];
    foreach ($allMenus as $m) {
        $menuById[(int)$m['tm_id']] = $m;
    }
    foreach ($allMenus as $m) {
        $url = trim((string)($m['tm_url'] ?? ''));
        if ($url === '' || $url === '#') continue;
        if (menu_is_active($url)) {
            $root = $m;
            $visited = [];
            while ((int)$root['tm_parent_id'] !== 0) {
                $pid = (int)$root['tm_parent_id'];
                if (isset($visited[$pid]) || !isset($menuById[$pid])) break;
                $visited[$pid] = true;
                $root = $menuById[$pid];
            }
            $rootName = strtolower(trim((string)$root['tm_nama']));
            $rootUrl  = strtolower(trim((string)$root['tm_url'], " \t\n\r\0\x0B/"));

            if ($rootUrl === 'dashboard' || $rootUrl === 'pages') {
                return 'beranda';
            }
            if (strpos($rootName, 'dtsen') !== false || strpos($rootUrl, 'dtsen') !== false || strpos($rootName, 'kemiskinan') !== false) {
                return 'dtsen';
            }
            if (strpos($rootName, 'bansos') !== false || strpos($rootName, 'bantuan') !== false || strpos($rootName, 'verval') !== false || strpos($rootName, 'verivali') !== false) {
                return 'bansos';
            }
            if (strpos($rootName, 'pbi') !== false || strpos($rootUrl, 'pbi') !== false) {
                return 'pbi';
            }
            return 'akun';
        }
    }

    return '';
}

function nav_badge_counts(bool $forceRefresh = false): array
{
    static $fallback = [
        'submitted'          => 0,
        'usulan_bansos'      => 0,
        'dokumentasi_bansos' => 0,
        'perlinsos'          => 0,
        'tanda_terima_honor' => 0,
    ];

    try {
        return (new \App\Libraries\NavBadgeService())->getCounts(null, $forceRefresh);
    } catch (\Throwable $e) {
        log_message('error', '[nav_badge_counts] ' . $e->getMessage());
        return $fallback;
    }
}

function nav_badge_key_for_url(?string $url): ?string
{
    $u = strtolower(trim((string) $url, " \t\n\r\0\x0B/"));

    switch ($u) {
        case 'pembaruan-keluarga/submitted':
        case 'dtsen-se':
            return 'submitted';
        case 'usulan-bansos':
            return 'usulan_bansos';
        case 'bansos-kks':
            return 'dokumentasi_bansos';
        case 'perlinsos':
            return 'perlinsos';
        case 'tanda-terima-honor':
            return 'tanda_terima_honor';
        default:
            return null;
    }
}

function nav_badge_label(string $key): string
{
    switch ($key) {
        case 'submitted':
            return 'Submitted: data antre';
        case 'usulan_bansos':
            return 'Usulan Bansos: data draft';
        case 'dokumentasi_bansos':
            return 'Dokumentasi Bansos: menunggu validasi';
        case 'perlinsos':
            return 'Perlinsos: belum verifikasi';
        case 'tanda_terima_honor':
            $roleId = (int) (session()->get('role_id') ?? 99);
            return $roleId <= 3
                ? 'Tanda Terima Honor: sudah TTD, menunggu disalurkan'
                : 'Tanda Terima Honor: menunggu tanda tangan Anda';
        default:
            return 'Menunggu tindakan';
    }
}

function nav_badge_for_url(?string $url): array
{
    $key = nav_badge_key_for_url($url);
    if ($key === null) {
        return [
            'key'   => null,
            'count' => 0,
            'label' => '',
        ];
    }

    $counts = nav_badge_counts();

    return [
        'key'   => $key,
        'count' => (int) ($counts[$key] ?? 0),
        'label' => nav_badge_label($key),
    ];
}

function nav_badge_sum_for_items(array $items, int $userRole = 99, bool $recursive = true): array
{
    $uniqueKeys = [];

    $collect = function (array $list) use (&$collect, &$uniqueKeys, $userRole, $recursive): void {
        foreach ($list as $item) {
            if ((int) ($item['tm_status'] ?? 1) !== 1) {
                continue;
            }
            if ((int) ($item['tm_grup_akses'] ?? 99) < $userRole) {
                continue;
            }
            if (($item['tm_url'] ?? '') === 'pembaruan-keluarga/pemulihan') {
                continue;
            }

            $key = nav_badge_key_for_url($item['tm_url'] ?? '');
            if ($key !== null) {
                $uniqueKeys[$key] = $key;
            }

            if ($recursive && !empty($item['tm_id'])) {
                $children = menu_child($item['tm_id']);
                if (!empty($children)) {
                    $collect($children);
                }
            }
        }
    };

    $collect($items);

    $counts = nav_badge_counts();
    $total = 0;
    foreach ($uniqueKeys as $k) {
        $total += (int) ($counts[$k] ?? 0);
    }

    return [
        'keys'  => array_values($uniqueKeys),
        'count' => $total,
    ];
}

function nav_badge_format(int $count, int $cap = 999): string
{
    return $count > $cap ? ($cap . '+') : (string) $count;
}

function render_nav_badge(string $keysCsv, int $count, string $variantClass = '', string $title = '', int $cap = 999): string
{
    $keysAttr  = esc($keysCsv);
    $classAttr = trim('sinden-notif-badge ' . $variantClass . ($count <= 0 ? ' d-none' : ''));
    $titleAttr = esc($title !== '' ? $title : 'Menunggu tindakan');
    $ariaAttr  = esc(($title !== '' ? $title : 'Notifikasi') . ': ' . $count);
    $text      = esc(nav_badge_format($count, $cap));

    return '<span class="' . esc($classAttr) . '" data-badge-keys="' . $keysAttr . '" data-badge-cap="' . (int) $cap . '" title="' . $titleAttr . '" aria-label="' . $ariaAttr . '">' . $text . '</span>';
}

