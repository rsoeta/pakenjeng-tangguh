<?php

$user_image = session()->get('user_image');
$user = session()->get('role_id');

// connect to request uri
$request = \Config\Services::request();
$uri = $request->getUri()->getSegment(1);
$menus = menu()
?>

<aside class="main-sidebar sidebar-sinden elevation-4" style="background: linear-gradient(180deg, #135d54 0%, #2EC4B6 100%);">

    <!-- 🚀 Semua elemen dimasukkan ke dalam div.sidebar agar ikut ter-scroll dan tidak mengambang -->
    <div class="sidebar">

        <!-- AREA LOGO & TITLE -->
        <div class="mt-1 border-bottom border-secondary text-center">
            <a href="/pages" class="d-block text-decoration-none text-center">
                <!-- Class brand-image dibuang agar logo tidak dipaksa mengecil oleh bawaan AdminLTE -->
                <img src="<?= logoApp(); ?>" alt="Logo SINDEN" style="max-height: 40px; opacity: .9;">
            </a>
            <div class="mb-2 d-flex flex-column text-center">
                <!-- nameApp() dihapus, sisa titleApp() -->
                <span class="text-light" style="font-size: 0.75rem; line-height: 1.3;">
                    <?= titleApp(); ?>
                </span>
            </div>
        </div>

        <div class="px-3 mb-2">
            <span class="text-uppercase text-light text-xs font-weight-bold">Menu Utama</span>
        </div>

        <nav class="mt-2">
            <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">

                <?php foreach ($menus as $menu) : ?>

                    <?php
                    // Validasi akses menu
                    if ($menu['tm_status'] != 1 || $menu['tm_grup_akses'] < $user) continue;

                    // 👇 TAMBAHKAN BARIS INI UNTUK MENYEMBUNYIKANNYA DARI SIDEBAR 👇
                    if ($menu['tm_url'] === 'pembaruan-keluarga/pemulihan') continue;

                    // Apakah menu ini punya child?
                    $children = menu_child($menu['tm_id']);
                    $hasChild = !empty($children);

                    // Tentukan apakah parent harus terbuka
                    $isMenuOpen = $hasChild && menu_is_open($children);

                    // Tentukan apakah menu ini aktif
                    $isActive = menu_is_active($menu['tm_url']);
                    ?>

                    <?php if ($menu['tm_parent_id'] == 0) : ?>

                        <?php
                        $lvl1BadgeHtml = '';
                        $lvl1BadgeClass = '';
                        if ($hasChild) {
                            $lvl1ParentBadge = nav_badge_sum_for_items($children, (int) $user, true);
                            if (!empty($lvl1ParentBadge['keys'])) {
                                $lvl1BadgeClass = 'has-notif-badge-parent';
                                $lvl1BadgeHtml = render_nav_badge(
                                    implode(',', $lvl1ParentBadge['keys']),
                                    $lvl1ParentBadge['count'],
                                    'sinden-notif-badge--sidebar sinden-notif-badge--sidebar-parent',
                                    'Total notifikasi submenu'
                                );
                            }
                        } else {
                            $lvl1Badge = nav_badge_for_url($menu['tm_url'] ?? '');
                            if (!empty($lvl1Badge['key'])) {
                                $lvl1BadgeClass = 'has-notif-badge';
                                $lvl1BadgeHtml = render_nav_badge(
                                    $lvl1Badge['key'],
                                    $lvl1Badge['count'],
                                    'sinden-notif-badge--sidebar',
                                    $lvl1Badge['label']
                                );
                            }
                        }
                        ?>

                        <!-- MENU LEVEL 1 -->
                        <li class="nav-item <?= $isMenuOpen ? 'menu-open' : ''; ?>">

                            <a href="<?= $hasChild ? '#' : menu_url($menu['tm_url']); ?>"
                                class="nav-link <?= ($isActive || $isMenuOpen) ? 'active' : ''; ?> <?= $lvl1BadgeClass; ?>">

                                <i class="nav-icon <?= $menu['tm_icon']; ?> mr-1"></i>
                                <p>
                                    <?= $menu['tm_nama']; ?>
                                    <?php if ($hasChild) : ?>
                                        <i class="right fas fa-angle-left"></i>
                                    <?php endif; ?>
                                </p>
                                <?= $lvl1BadgeHtml; ?>
                            </a>

                            <?php if ($hasChild) : ?>
                                <ul class="nav nav-treeview nav-second-level" style="display: <?= $isMenuOpen ? 'block' : 'none'; ?>;">

                                    <?php foreach ($children as $child) : ?>

                                        <?php
                                        if ($child['tm_status'] != 1 || $child['tm_grup_akses'] < $user) continue;

                                        $child2 = menu_child_child($child['tm_id']);
                                        $hasChild2 = !empty($child2);

                                        $isOpen2 = $hasChild2 && menu_is_open($child2);
                                        $isActive2 = menu_is_active($child['tm_url']);

                                        $lvl2BadgeHtml = '';
                                        $lvl2BadgeClass = '';
                                        if ($hasChild2) {
                                            $lvl2ParentBadge = nav_badge_sum_for_items($child2, (int) $user, true);
                                            if (!empty($lvl2ParentBadge['keys'])) {
                                                $lvl2BadgeClass = 'has-notif-badge-parent';
                                                $lvl2BadgeHtml = render_nav_badge(
                                                    implode(',', $lvl2ParentBadge['keys']),
                                                    $lvl2ParentBadge['count'],
                                                    'sinden-notif-badge--sidebar sinden-notif-badge--sidebar-parent',
                                                    'Total notifikasi submenu'
                                                );
                                            }
                                        } else {
                                            $lvl2Badge = nav_badge_for_url($child['tm_url'] ?? '');
                                            if (!empty($lvl2Badge['key'])) {
                                                $lvl2BadgeClass = 'has-notif-badge';
                                                $lvl2BadgeHtml = render_nav_badge(
                                                    $lvl2Badge['key'],
                                                    $lvl2Badge['count'],
                                                    'sinden-notif-badge--sidebar',
                                                    $lvl2Badge['label']
                                                );
                                            }
                                        }
                                        ?>

                                        <li class="nav-item <?= $isOpen2 ? 'menu-open' : ''; ?>">

                                            <a href="<?= $hasChild2 ? '#' : menu_url($child['tm_url']); ?>"
                                                class="nav-link <?= ($isActive2 || $isOpen2) ? 'active' : ''; ?> <?= $lvl2BadgeClass; ?>">

                                                <i class="nav-icon <?= $child['tm_icon']; ?> mr-1"></i>
                                                <p>
                                                    <?= $child['tm_nama']; ?>
                                                    <?php if ($hasChild2) : ?>
                                                        <i class="right fas fa-angle-left"></i>
                                                    <?php endif; ?>
                                                </p>
                                                <?= $lvl2BadgeHtml; ?>
                                            </a>

                                            <?php if ($hasChild2) : ?>
                                                <ul class="nav nav-treeview nav-third-level" style="display: <?= $isOpen2 ? 'block' : 'none'; ?>;">

                                                    <?php foreach ($child2 as $child_lvl2) : ?>

                                                        <?php
                                                        if ($child_lvl2['tm_status'] != 1 || $child_lvl2['tm_grup_akses'] < $user) continue;

                                                        $child3 = menu_child_child_child($child_lvl2['tm_id']);
                                                        $hasChild3 = !empty($child3);

                                                        $isActive3 = menu_is_active($child_lvl2['tm_url']);
                                                        $lvl3Badge = nav_badge_for_url($child_lvl2['tm_url'] ?? '');
                                                        $lvl3BadgeClass = !empty($lvl3Badge['key']) ? 'has-notif-badge' : '';
                                                        $lvl3BadgeHtml = !empty($lvl3Badge['key']) ? render_nav_badge(
                                                            $lvl3Badge['key'],
                                                            $lvl3Badge['count'],
                                                            'sinden-notif-badge--sidebar',
                                                            $lvl3Badge['label']
                                                        ) : '';
                                                        ?>

                                                        <li class="nav-item">

                                                            <a href="<?= menu_url($child_lvl2['tm_url']); ?>"
                                                                class="nav-link <?= $isActive3 ? 'active' : ''; ?> <?= $lvl3BadgeClass; ?>">

                                                                <i class="nav-icon <?= $child_lvl2['tm_icon']; ?> mr-1"></i>
                                                                <p><?= $child_lvl2['tm_nama']; ?></p>
                                                                <?= $lvl3BadgeHtml; ?>
                                                            </a>

                                                        </li>

                                                    <?php endforeach; ?>

                                                </ul>
                                            <?php endif; ?>

                                        </li>

                                    <?php endforeach; ?>

                                </ul>
                            <?php endif; ?>

                        </li>

                    <?php endif; ?>

                <?php endforeach; ?>


                <!-- Logout -->
                <li class="nav-item" id="keluar">
                    <a href="/logout" class="nav-link">
                        <i class="nav-icon fa-fw fa fa-sign-out-alt"></i>
                        <p>Logout</p>
                    </a>
                </li>

            </ul>
        </nav>
        <!-- /.sidebar-menu -->

</aside>