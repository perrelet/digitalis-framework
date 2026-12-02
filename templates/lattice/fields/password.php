<?php if (!defined('ABSPATH')) exit; ?>
<?= $element ?>
<?php if ($button) echo $show; ?>
<?php if ($strength): ?>
<p class='password-strength' id='<?= esc_attr($id) ?>-strength' aria-live='polite'></p>
<label class='password-weak' hidden><input type='checkbox' class='password-weak-confirm'> <?= esc_html($weak_label) ?></label>
<?php endif; ?>
