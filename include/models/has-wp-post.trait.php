<?php

declare(strict_types=1);

namespace Lattice;

use stdClass;
use WP_Post;
use WP_Comment_Query;

trait Has_WP_Post {

    use Has_WP_Model, Has_WP_Meta, Has_Fields;

    protected $staged_terms = [];
    protected $staged_thumbnail_id;

    protected $wp_post;

    protected function init_wp_model (mixed $data) : void {

        if (is_int($data)) {

            $wp_post = WP_Post::get_instance($data);

        } else if ($data instanceof WP_Post) {

            $wp_post = $data;

        } else {

            $wp_post = new WP_Post((object) $data);

        }

        if ($wp_post instanceof WP_Post) $wp_post = $this->prepare_wp_post($wp_post);

        $this->set_wp_post($wp_post);

    }

    protected function prepare_wp_post (WP_Post $wp_post) : WP_Post {

        return $wp_post;

    }

    public function get_wp_post () : ?WP_Post {

        return $this->wp_post;

    }

    public function set_wp_post ($wp_post) : static {

        $this->touch_record();

        $wp_post->ID = $this->get_id();
        $this->wp_post = $wp_post;
        return $this;

    }

    // Traits

    public function get_wp_model () : ?WP_Post {

        return $this->wp_post;

    }

    public function get_wp_model_id () : int|string|null {

        return $this->wp_post->ID;

    }

    public function get_wp_cache_group () : string {

        return 'posts';
    
    }

    public function get_wp_meta_type () : string {

        return 'post';

    }

    // Encapsulation

    public function get_slug () : string {
        
        return $this->wp_post->post_name;
        
    }

    public function set_slug ($slug) : static {

        return $this->set_wp_model_prop('post_name', $slug);

    }

    public function get_guid () : string {

        return get_the_guid($this->wp_post);

    }

    public function set_guid ($guid) : static {

        return $this->set_wp_model_prop('guid', $guid);

    }

    public function get_css_classes (string|array $class = '') : array {

        return get_post_class($class, $this->wp_post);

    }

    public function get_title () : string {

        return get_the_title($this->wp_post);

    }

    public function set_title ($title) : static {

        return $this->set_wp_model_prop('post_title', $title);

    }

    public function get_content (bool $apply_filters = true, ?string $more_link_text = null, bool $strip_teaser = false) : string {

        return $this->remember('content:' . serialize([$apply_filters, $more_link_text, $strip_teaser]), function () use ($apply_filters, $more_link_text, $strip_teaser) {

            $content = get_the_content($more_link_text, $strip_teaser, $this->wp_post);

            return $apply_filters ? apply_filters('the_content', $content) : $content;

        });

    }

    public function set_content ($content) : static {

        return $this->set_wp_model_prop('post_content', $content);

    }

    public function get_excerpt (bool $force_trim = false) : string {

        $excerpt = get_the_excerpt($this->wp_post);

        if ($force_trim) $excerpt = wp_trim_words($excerpt, apply_filters('excerpt_length', (int) _x('55', 'excerpt_length')), apply_filters('excerpt_more', ' ' . '[&hellip;]'));

        return $excerpt;

    }

    public function set_excerpt ($excerpt) : static {
    
        return $this->set_wp_model_prop('post_excerpt', $excerpt);
    
    }

    public function get_status () : false|string {

        return get_post_status($this->wp_post);

    }

    public function set_status ($status) : static {
    
        return $this->set_wp_model_prop('post_status', $status);
    
    }

    public function is_auto_draft () : bool {

        return $this->get_status() == 'auto-draft';

    }

    public function is_sticky () : bool {

        return is_sticky($this->wp_post->ID);

    }

    // Type

    public function get_post_type () : string {

        return $this->wp_post->post_type;

    }

    public function set_post_type ($post_type) : static {
    
        return $this->set_wp_model_prop('post_type', $post_type);
    
    }

    public function get_post_type_object () : ?\WP_Post_Type {

        return get_post_type_object($this->get_post_type());

    }

    // URLs

    public function get_permalink (bool $leavename = false) : false|string {

        return get_permalink($this->wp_post, $leavename);

    }

    public function get_url (bool $leavename = false) : string|false {

        return $this->get_permalink($leavename);

    }

    public function get_edit_url (string|false $context = false) : ?string {

        return get_edit_post_link($this->wp_post, $context);

    }

    public function get_archive_url () : false|string {
    
        return get_post_type_archive_link($this->get_post_type());
    
    }

    // Dates

    public function get_date (string $format = '') : string|int|false {

        return get_the_date($format, $this->wp_post);

    }

    public function get_date_modified (string $format = '') : false|int|string {

        return get_the_modified_date($format, $this->wp_post);

    }

    public function get_post_datetime (string $field = 'date', string $source = 'local') : \DateTimeImmutable|false {

        return get_post_datetime($this->wp_post, $field, $source);

    }

    public function get_post_time (string $format = 'U', bool $gmt = false, bool $translate = false) : false|int|string {

        return get_post_time($format, $gmt, $this->wp_post, $translate);

    }

    public function get_time_modified (string $format = 'U', bool $gmt = false, bool $translate = false) : false|int|string {

        return get_post_modified_time($format, $gmt, $this->wp_post, $translate);

    }

    public function get_post_timestamp (string $field = 'date') : false|int {

        return get_post_timestamp($this->wp_post, $field);

    }

    public function set_date ($date) : static {
    
        return $this->set_wp_model_prop('post_date', $date);
    
    }

    public function set_date_gmt ($date) : static {
    
        return $this->set_wp_model_prop('post_date_gmt', $date);
    
    }

    // Author

    public function get_author_id () : int {

        return (int) $this->wp_post->post_author;

    }

    public function set_author_id ($author_id) : static {
    
        return $this->set_wp_model_prop('post_author', $author_id);

    }

    public function get_author (?bool $auto_resolve = true) : ?User {

        return User::get_instance($this->get_author_id(), $auto_resolve);

    }

    public function set_author (mixed $user) : static {
    
        if (($user instanceof User) && ($user_id = $user->get_id())) $this->set_author_id($user_id);
        return $this;
    
    }

    // Attachments

    public function get_attached_media (string|array $post_mime_type = '') : array {

        return get_attached_media($post_mime_type, $this->wp_post->ID);

    }

    public function get_attachments (string|array $post_mime_type = '') : array {
    
        $models = [];

        if ($attachments = $this->get_attached_media($post_mime_type)) foreach ($attachments as $attachment) {
        
            if ($model = Attachment::get_instance($attachment)) $models[] = $model;
        
        }

        return $models;
    
    }

    public function has_thumbnail () : bool {
        
        return has_post_thumbnail($this->wp_post->ID);
        
    }

    public function has_image () : bool {
        
        return $this->has_thumbnail();
        
    }

    public function get_thumbnail (string|array $size = 'post-thumbnail', string|array $attr = '') : string {

        return get_the_post_thumbnail($this->wp_post->ID, $size, $attr);

    }

    public function get_image (string|array $size = 'post-thumbnail', string|array $attr = '') : string {

        return $this->get_thumbnail($size, $attr);

    }

    public function get_thumbnail_url (string|array $size = 'post-thumbnail') : false|string {

        return get_the_post_thumbnail_url($this->wp_post->ID, $size);

    }

    public function get_image_url (string|array $size = 'post-thumbnail') : string|false {

        return $this->get_thumbnail_url($size);

    }

    public function get_thumbnail_id () : int|false {

        return $this->staged_thumbnail_id ?? get_post_thumbnail_id($this->wp_post->ID);

    }

    public function stage_thumbnail_id (int $attachment_id) : static {

        $this->touch_record();

        $this->staged_thumbnail_id = $attachment_id;
        $this->dirty               = true;

        return $this;

    }

    public function get_image_id () : int|false {
        
        return $this->get_thumbnail_id();
        
    }

    // Terms

    public function get_terms (string $tax_or_term) : mixed {

        if (is_subclass_of($tax_or_term, Term::class)) {

            return Call::static($tax_or_term, 'query_post', $this);

        } else {

            return get_the_terms($this->wp_post->ID, $tax_or_term);

        }

    }

    public function has_term (string|int|array $term = '', string $taxonomy = '') : bool {
        
        return has_term($term, $taxonomy, $this->wp_post->ID);
        
    }

    public function get_term_ids (string $taxonomy) : array {

        if (array_key_exists($taxonomy, $this->staged_terms)) return $this->staged_terms[$taxonomy];

        $ids = wp_get_object_terms($this->wp_post->ID, $taxonomy, ['fields' => 'ids']);

        return is_wp_error($ids) ? [] : array_map('intval', $ids);

    }

    // Written by save(), where set_terms() writes at once.
    public function stage_terms (array $term_ids, string $taxonomy) : static {

        $this->touch_record();

        $this->staged_terms[$taxonomy] = array_map('intval', $term_ids);
        $this->dirty                   = true;

        return $this;

    }

    protected function take_staged_input () : array {

        $input = array_filter([
            'tax_input'  => $this->staged_terms,
            'meta_input' => is_null($this->staged_thumbnail_id) ? [] : ['_thumbnail_id' => $this->staged_thumbnail_id ?: ''],
        ]);

        $this->staged_terms        = [];
        $this->staged_thumbnail_id = null;

        return $input;

    }

    public function set_terms (string|int|array $terms, string $taxonomy = 'post_tag', bool $append = false) : \WP_Error|array|false {

        $this->touch_record();
    
        return wp_set_post_terms($this->wp_post->ID, $terms, $taxonomy, $append);
    
    }

    public function add_terms (string|int|array $terms, string $taxonomy = 'post_tag') : array|false|\WP_Error {

        $this->touch_record();
    
        return $this->set_terms($terms, $taxonomy, true);
    
    }

    public function remove_terms (string|int|array $terms, string $taxonomy = 'post_tag') : \WP_Error|bool {
    
        return wp_remove_object_terms($this->wp_post->ID, $terms, $taxonomy);
    
    }

    // Post Parent

    public function has_post_parent () : bool {

        return has_post_parent($this->wp_post);

    }

    public function get_post_parent () : ?WP_Post {

        return get_post_parent($this->wp_post);

    }

    public function get_parent_id () : int {

        return $this->wp_post->post_parent;

    }

    public function set_parent_id ($parent_id) : static {

        return $this->set_wp_model_prop('post_parent', (int) $parent_id);

    }

    // get_parent() lives on the Post base class: it needs explicit
    // Post::get_instance() dispatch (resets late static binding for the
    // registry walker) — an explicit class ref doesn't belong in a mixin trait.

    public function set_parent (mixed $post) : static {

        if (($post instanceof Post) && ($post_id = $post->get_id())) $this->set_parent_id($post_id);
        return $this;

    }

    public function get_ancestor_ids () : array {

        return get_post_ancestors($this->wp_post);

    }

    /** @return list<static> */
    public function get_ancestors () : array {

        return static::get_instances($this->get_ancestor_ids());

    }

    // Revisions

    public function is_revisions_enabled () : bool {

        return wp_revisions_enabled($this->wp_post);

    }

    public function get_max_revisions () : int {
    
        return wp_revisions_to_keep($this->wp_post);
    
    }

    /** @return list<Revision> */
    public function get_revisions () : array {

        return Revision::get_instances(wp_get_post_revisions($this->wp_post, $args = null));

    }

    public function get_latest_revision_id_and_total_count () : \WP_Error|array {

        return wp_get_latest_revision_id_and_total_count($this->wp_post);

    }

    public function get_latest_revision_id () : ?int {

        $info = $this->get_latest_revision_id_and_total_count();
        return is_array($info) ? ($info['latest_id'] ?? null) : null;

    }

    public function get_latest_revision () : ?Revision {

        return ($id = $this->get_latest_revision_id()) ? Revision::get_instance($id) : null;

    }

    public function get_revision_count () : ?int {

        $info = $this->get_latest_revision_id_and_total_count();
        return is_array($info) ? ($info['count'] ?? null) : null;

    }

    public function get_revisions_url () : ?string {

        return wp_get_post_revisions_url($this->wp_post);

    }

    public function get_autosave (int $user_id = 0) : WP_Post|false {

        return wp_get_post_autosave($this->wp_post->ID, $user_id);

    }

    // Comments

    /** @return list<Comment> */
    public function get_comments (array $args = []) : array {

        $args['post_id'] = $this->get_id();

        return Comment::get_instances((new WP_Comment_Query())->query($args));
    
    }

    public function get_comment_count (array $args = []) : array|int|string {

        if ($args) {

            $args['post_id'] = $this->get_id();
            $args['count']   = true;

            return (new WP_Comment_Query())->query($args);

        } else {

            return get_comments_number($this->wp_post);

        }

    }

    public function get_comments_url () : string {

        return get_comments_link($this->wp_post);

    }

    public function get_comment_count_text (string|false $zero = false, string|false $one = false, string|false $more = false) : string {

        return get_comments_number_text($zero, $one, $more, $this->wp_post);

    }

    public function is_comments_open () : bool {

        return comments_open($this->wp_post);

    }

    public function is_pings_open () : bool {

        return pings_open($this->wp_post);

    }

    public function get_reply_url (array $args = []) : false|string {

        return get_post_reply_link($args, $this->wp_post);

    }

    public function get_cancel_reply_url (string $link_text = '') : string {

        return get_cancel_comment_reply_link($link_text, $this->wp_post);

    }

    public function get_comment_id_fields () : string {

        return get_comment_id_fields($this->wp_post);

    }

    public function get_comment_form_title (string|false $no_reply_text = false, string|false $reply_text = false, bool $link_to_parent = true) : false|string {

        ob_start();
        comment_form_title($no_reply_text, $reply_text, $link_to_parent, $this->wp_post);

        return ob_get_clean();

    }

    public function get_comment_form (array $args = []) : false|string {

        ob_start();
        comment_form($args, $this->wp_post);
        $html = ob_get_contents();
        ob_end_clean();
        return $html;

    }

    // Templates

    public function get_template_slug () : false|string {

        return get_page_template_slug($this->wp_post);

    }

    // Password Protection

    public function is_password_protected () : bool {

        return post_password_required($this->wp_post);

    }

    public function get_password_form () : string {

        return get_the_password_form($this->wp_post);

    }

    public function set_password ($password) : static {

        return $this->set_wp_model_prop('post_password', $password);

    }

    // Data Access

    /* public function reload_wp_post () {

        $this->init_wp_model($this->id);
    
    } */


}