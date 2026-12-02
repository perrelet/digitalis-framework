<?php
// ACF's add_row() and add_sub_row() answer the new row count or false (api-template.php); the ACF stubs say boolean.
/**
 * @param string $selector
 * @param array<mixed>|false $row
 * @param mixed $post_id
 * @return int|false
 */
function add_row ($selector, $row = false, $post_id = false) {}
/**
 * @param string $selector
 * @param array<mixed>|false $row
 * @param mixed $post_id
 * @return int|false
 */
function add_sub_row ($selector, $row = false, $post_id = false) {}
