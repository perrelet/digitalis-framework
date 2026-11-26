<?php if (!defined('ABSPATH')) exit; ?>
<lattice-debugger-chip data-index="<?= esc_attr($view_index) ?>">
    🤖 <?= $title ?>
</lattice-debugger-chip>
<lattice-debugger
    <?= $open ? 'open' : '' ?>
    data-closable="<?= esc_attr($closable) ?>"
    data-index="<?= esc_attr($view_index) ?>"
    style="--index: <?= esc_attr($view_index) ?>; z-index: calc(2147483647 - var(--index)) !important;"
>
    <header>
        <?php if ($closable): ?>
            <button onclick="this.closest(`lattice-debugger`).toggle();"><span></span></button>
            <button onclick="this.closest(`lattice-debugger`).collapseToggle();"><span></span></button>
        <?php endif; ?>
        <button onclick="this.closest(`lattice-debugger`).scrollTop();"><span></span></button>
        <button onclick="this.closest(`lattice-debugger`).scrollPrev();"><span></span></button>
        <button onclick="this.closest(`lattice-debugger`).scrollNext();"><span></span></button>
        <button onclick="this.closest(`lattice-debugger`).scrollBottom();"><span></span></button>
        <button onclick="location.reload();"><span></span></button>
    </header>
    <main>
        <info>
            <h1><?= $title ?> 🤖</h1>
            <path><?= $debug_path ?></path>
        </info>
        <div backtrace>
            <label onclick="this.nextElementSibling.toggleAttribute(`open`);">Debug Backtrace [<?= count($backtrace) ?> Frames]</label>
            <code>
                <?= $bt_html ?>
            </code>
        </div>
        <?php foreach ($values as $i => $value) {
            echo new Lattice\Debug_Code_Block([
                'label' => $arg_names[$i] ?? false,
                'code'  => $value,
            ]);
        } ?>
    </main>
</lattice-debugger>