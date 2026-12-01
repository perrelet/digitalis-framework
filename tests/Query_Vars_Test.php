<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Lattice\Query_Vars;
final class Query_Vars_Test extends TestCase {
    public function test_construction_seeds_empty_meta_and_tax_queries (): void {
        $this->assertSame(['meta_query' => [], 'tax_query' => [], 'post_type' => 'post'], (new Query_Vars(['post_type' => 'post']))->get_vars());
    }
    public static function merges (): array {
        return [
            'post_status strings combine'        => [['post_status' => 'publish'], ['post_status' => 'draft'], 'post_status', ['publish', 'draft']],
            'post_type strings combine'          => [['post_type' => 'project'], ['post_type' => 'document'], 'post_type', ['project', 'document']],
            'any wins on post_type'              => [['post_type' => 'project'], ['post_type' => 'any'], 'post_type', 'any'],
            'any held on post_type stays'        => [['post_type' => 'any'], ['post_type' => 'project'], 'post_type', 'any'],
            'lists append without duplicates'    => [['post__in' => [1, 2]], ['post__in' => [2, 3]], 'post__in', [1, 2, 3]],
            'a scalar replaces'                  => [['posts_per_page' => 10], ['posts_per_page' => 5], 'posts_per_page', 5],
            'null is skipped'                    => [['author' => 7], ['author' => null], 'author', 7],
            'empty string is skipped'            => [['author' => 7], ['author' => ''], 'author', 7],
            'empty array is skipped'             => [['author' => 7], ['author' => []], 'author', 7],
            'zero is applied'                    => [['posts_per_page' => 10], ['posts_per_page' => 0], 'posts_per_page', 0],
            'false is applied'                   => [['ignore_sticky_posts' => true], ['ignore_sticky_posts' => false], 'ignore_sticky_posts', false],
            'string zero is applied'             => [['author' => 7], ['author' => '0'], 'author', '0'],
            'meta clauses append'                => [['meta_query' => [['key' => 'a']]], ['meta_query' => [['key' => 'b']]], 'meta_query', [['key' => 'a'], ['key' => 'b']]],
            'an OR group keeps its relation'     => [[], ['meta_query' => ['relation' => 'OR', ['key' => 'a'], 'sort' => ['key' => 'b']]], 'meta_query', ['relation' => 'OR', ['key' => 'a'], 'sort' => ['key' => 'b']]],
            'an OR group joins an AND list'      => [['meta_query' => [['key' => 'a']]], ['meta_query' => ['relation' => 'OR', ['key' => 'b'], ['key' => 'c']]], 'meta_query', ['relation' => 'AND', ['key' => 'a'], ['relation' => 'OR', ['key' => 'b'], ['key' => 'c']]]],
            'AND lists keep clause names'        => [['meta_query' => ['first' => ['key' => 'a']]], ['meta_query' => [['key' => 'b'], 'first' => ['key' => 'a']]], 'meta_query', ['first' => ['key' => 'a'], ['key' => 'b']]],
            'a taken name keeps its clause'      => [['meta_query' => ['sort' => ['key' => 'a']]], ['meta_query' => ['sort' => ['key' => 'b']]], 'meta_query', ['sort' => ['key' => 'a'], ['key' => 'b']]],
            'a name comes with its twin'         => [['meta_query' => [['key' => 'a']]], ['meta_query' => ['sort' => ['key' => 'a']]], 'meta_query', [['key' => 'a'], 'sort' => ['key' => 'a']]],
        ];
    }
    #[DataProvider('merges')]
    public function test_merge (array $start, array $merge, string $key, mixed $expected): void {
        $this->assertSame($expected, (new Query_Vars($start))->merge($merge)->get($key));
    }
    public function test_the_same_group_merged_twice_stays_one (): void {
        $or = ['relation' => 'OR', ['key' => 'a'], ['key' => 'b']];
        $this->assertSame($or, (new Query_Vars())->merge(['meta_query' => $or])->merge(['meta_query' => $or])->get('meta_query'));
    }
    public function test_an_add_after_an_OR_group_joins_it_under_AND (): void {
        $or = ['relation' => 'OR', ['taxonomy' => 'a', 'terms' => [1]], ['taxonomy' => 'b', 'terms' => [2]]];
        $qv = (new Query_Vars())->merge(['tax_query' => $or])->add_tax_query(['taxonomy' => 'c', 'terms' => [3]]);
        $this->assertSame(['relation' => 'AND', $or, ['taxonomy' => 'c', 'terms' => [3]]], $qv->get('tax_query'));
    }
    public function test_an_add_after_an_OR_group_lands_once (): void {
        $or = ['relation' => 'OR', ['key' => 'a'], ['key' => 'b']];
        $qv = (new Query_Vars())->merge(['meta_query' => $or])->add_meta_query(['key' => 'c'])->add_meta_query(['key' => 'c'])->merge(['meta_query' => $or]);
        $this->assertSame(['relation' => 'AND', $or, ['key' => 'c']], $qv->get('meta_query'));
    }
    public function test_an_add_appends_to_an_AND_list_once (): void {
        $qv = (new Query_Vars())->add_meta_query(['key' => 'a'])->add_meta_query(['key' => 'b'])->add_meta_query(['key' => 'a']);
        $this->assertSame([['key' => 'a'], ['key' => 'b']], $qv->get('meta_query'));
    }
    public function test_allow_empty_lets_null_through (): void {
        $this->assertNull((new Query_Vars(['author' => 7]))->merge(['author' => null], true)->get('author'));
    }
    public function test_overwrite_replaces_unconditionally (): void {
        $qv = new Query_Vars(['post_status' => 'publish']);
        $this->assertSame('trash', $qv->overwrite(['post_status' => 'trash'])->get('post_status'));
    }
    public function test_upsert_updates_a_match_and_adds_a_miss (): void {
        $qv = new Query_Vars(['meta_query' => ['relation' => 'AND', ['key' => 'a', 'value' => 1], ['relation' => 'OR', ['key' => 'b', 'value' => 2]]]]);
        $qv->upsert_meta_query('b', ['value' => 3]);
        $qv->upsert_meta_query('c', ['key' => 'c', 'value' => 4]);
        $this->assertSame([1, 0], $qv->find_meta_query_path('b'));
        $this->assertSame(['key' => 'b', 'value' => 3], $qv->get_meta_block([1, 0]));
        $this->assertSame([2], $qv->find_meta_query_path('c'));
        $this->assertSame(4, $qv->get_meta_block([2])['value']);
        $this->assertNull($qv->find_meta_query_path('z'));
    }
    public function test_a_block_is_a_reference_into_the_vars (): void {
        $qv = new Query_Vars(['tax_query' => [['taxonomy' => 'genre', 'terms' => [1]]]]);
        $qv->get_tax_block($qv->find_tax_query_path('genre'))['terms'] = [2];
        $this->assertSame([2], $qv['tax_query'][0]['terms']);
    }
}
