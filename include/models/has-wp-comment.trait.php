<?php

declare(strict_types=1);

namespace Lattice;

use stdClass;
use DateTime;
use DateTimeZone;
use WP_Comment;
use WP_User;

trait Has_WP_Comment {

    use Has_WP_Model, Has_WP_Meta, Has_Fields;

    protected $wp_comment;

    protected function init_wp_model (mixed $data) : void {

        if (is_int($data)) {

            $this->set_wp_comment(WP_Comment::get_instance($data));

        } else if ($data instanceof WP_Comment) {

            $this->set_wp_comment($data);

        } else {

            $this->set_wp_comment(new WP_Comment((object) $data));

        }

    }

    public function get_wp_comment () : ?WP_Comment {

        return $this->wp_comment;

    }

    public function set_wp_comment ($wp_comment) : static {

        $this->wp_comment = $wp_comment;
        return $this;

    }

    // Traits

    public function get_wp_model () : ?WP_Comment {

        return $this->wp_comment;

    }

    public function get_wp_model_id () : int|string|null {

        return $this->wp_comment->comment_ID;

    }

    public function get_wp_cache_group () : string {

        return 'comment';
    
    }

    public function get_wp_meta_type () : string {

        return 'comment';

    }

    // Encapsulation

    public function get_post_id  () : int|string {

        return $this->wp_comment->comment_post_ID;

    }

    public function set_post_id ($comment_post_ID) : static {

        return $this->set_wp_model_prop('comment_post_ID', $comment_post_ID);

    }

    public function get_author () : ?User {

        return User::get_by_username((string) $this->get_author_username());

    }

    public function get_author_username () : string|int {

        return $this->wp_comment->comment_author;

    }

    public function set_author (mixed $author) : static {

        if ($author instanceof User)         { $author = $author->get_username(); }
        else if ($author instanceof WP_User) { $author = $author->user_login; }
        else if (!is_string($author))        { $author = (($user = User::get_instance($author)) ? $user->get_username() : null); }

        if ($author) return $this->set_wp_model_prop('comment_author', $author);

        return $this;

    }

    public function get_author_email () : string {

        return $this->wp_comment->comment_author_email;

    }

    public function set_author_email ($email) : static {

        return $this->set_wp_model_prop('comment_author_email', $email);

    }

    public function get_author_email_link (string $link_text = '', string $before = '', string $after = '') : string {

        return get_comment_author_email_link($link_text, $before, $after, $this->wp_comment);

    }

    public function get_author_url () : string {

        return get_comment_author_url($this->wp_comment);

    }

    public function set_author_url ($url) : static {

        return $this->set_wp_model_prop('comment_author_url', $url);

    }

    public function get_author_link () : string {

        return get_comment_author_link($this->wp_comment);

    }

    public function get_comment_author_url_link (string $link_text = '', string $before = '', string $after = '') : string {
    
        return get_comment_author_url_link($link_text, $before, $after, $this->wp_comment);
    
    }

    public function get_author_ip () : string {

        return get_comment_author_IP($this->wp_comment);

    }

    public function set_author_ip ($ip) : static {

        return $this->set_wp_model_prop('comment_author_IP', $ip);

    }

    public function get_date () : string|int|null {

        return $this->wp_comment->comment_date;

    }

    public function get_datetime () : DateTime|false {
    
        return DateTime::createFromFormat('Y-m-d H:i:s', (string) $this->get_date());
    
    }

    public function set_date ($date) : static {

        if ($date instanceof DateTime) $date = $date->format('Y-m-d H:i:s');
        return $this->set_wp_model_prop('comment_date', $date);

    }

    public function get_date_gmt () : string|int|null {

        return $this->wp_comment->comment_date_gmt;

    }

    public function get_datetime_gmt () : DateTime|false {
    
        return DateTime::createFromFormat('Y-m-d H:i:s', (string) $this->get_date_gmt(), new DateTimeZone('GMT'));
    
    }

    public function set_date_gmt ($date) : static {

        if ($date instanceof DateTime) $date = $date->format('Y-m-d H:i:s');
        return $this->set_wp_model_prop('comment_date_gmt', $date);

    }

    public function get_comment_time (string $format = '', bool $gmt = false, bool $translate = true) : int|string {

        return get_comment_time($format, $gmt, $translate, $this->wp_comment);

    }

    public function get_content (array $args = []) : string {

        return get_comment_text($this->wp_comment, $args);

    }

    public function set_content ($content) : static {

        $this->wp_comment->comment_content = $content;
        return $this->set_wp_model_prop('comment_content', $content);

    }

    //

    public function get_comment_type () : string {

        return get_comment_type($this->wp_comment);

    }

    public function get_css_classes (string|array $css_class = '', mixed $post = null) : array {

        if ($post instanceof Post) $post = $post->get_wp_post();

        return get_comment_class($css_class, $this->wp_comment, $post);

    }

    public function get_excerpt () : string {

        return get_comment_excerpt($this->wp_comment);

    }

    public function get_url (array $args = []) : string {

        return get_comment_link($this->wp_comment, $args);

    }

    public function get_reply_url (array $args = [], mixed $post = null) : false|string|null {

        if ($post instanceof Post) $post = $post->get_wp_post();

        return get_comment_reply_link($args , $this->wp_comment, $post);

    }

}