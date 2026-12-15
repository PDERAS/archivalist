<?php

use Pderas\Archivalist\Archivalist;
use Pderas\Archivalist\Tests\Models\Post;

it('Creates model without archives', function () {
    $post = tap(new Post)->save();

    expect(Post::count())->toEqual(1);
    expect($post->archives()->count())->toEqual(0);
});

it('Updates to model saves archive', function () {
    $post = tap(new Post)->save();
    $post->title = 'Test';
    $post->save();

    expect(Post::count())->toEqual(1);
    expect($post->archives()->count())->toEqual(1);
});

it('First archive saves original model value', function () {
    $post = new Post;
    $post->title = 'first';
    $post->save();

    $post->title = 'second';
    $post->save();

    expect(Post::first()->title)->toEqual('second');
    expect($post->archives()->first()->data->title)->toEqual('first');
});

it("retrieves the full history when asked", function () {
    $post = new Post;
    $post->title = 'first';
    $post->content = 'no content';
    $post->save();

    $post->title = 'second';
    $post->content = 'some content';
    $post->save();

    $post->title = 'third';
    $post->content = 'a lot of content';
    $post->save();

    $history = $post->getHistory();

    expect($history[0])->toBeInstanceOf(Post::class);
    expect($history[0]->title)->toEqual('first');
    expect($history[0]->content)->toEqual('no content');

    expect($history[1])->toBeInstanceOf(Post::class);
    expect($history[1]->title)->toEqual('second');
    expect($history[1]->content)->toEqual('some content');

    expect($history[2])->toBeInstanceOf(Post::class);
    expect($history[2]->title)->toEqual('third');
    expect($history[2]->content)->toEqual('a lot of content');
});

it("Follows a complex history tree", function () {
    $post = new Post;
    $post->title = 'first';
    $post->content = '';
    $post->save();

    $post->content = 'some content';
    $post->save();

    $post->title = 'third';
    $post->content = 'a lot of content';
    $post->save();

    $post->title = 'forth';
    $post->save();

    $history = $post->getHistory();

    expect($history[0])->toBeInstanceOf(Post::class);
    expect($history[0]->title)->toEqual('first');
    expect($history[0]->content)->toEqual('');

    expect($history[1])->toBeInstanceOf(Post::class);
    expect($history[1]->title)->toEqual('first');
    expect($history[1]->content)->toEqual('some content');

    expect($history[2])->toBeInstanceOf(Post::class);
    expect($history[2]->title)->toEqual('third');
    expect($history[2]->content)->toEqual('a lot of content');

    expect($history[3])->toBeInstanceOf(Post::class);
    expect($history[3]->title)->toEqual('forth');
    expect($history[3]->content)->toEqual('a lot of content');
});

it("exposes a mass assignment update proxy on the facade", function () {
    for ($i = 0; $i < 5; $i++) {
        $p = new Post;
        $p->title = "Post: " . ($i + 1);
        $p->save();
    }

    Archivalist::proxy(Post::query())
        ->where('title', '!=', 'blah')
        ->where(function ($query) {
            return $query->where('content', '!=', 'doesnt exist')
                ->orWhereNull('content');
        })
        ->whereNull('content')
        ->whereIn('id', [1, 2, 3, 4, 5])
        ->update(['title' => 'New Title']);

    $history = Post::find(2)->getHistory();
    expect($history[0])->toBeInstanceOf(Post::class);
    expect($history[0]->title)->toEqual('Post: 2');
    expect($history[1])->toBeInstanceOf(Post::class);
    expect($history[1]->title)->toEqual('New Title');


    $history = Post::find(3)->getHistory();
    expect($history[0])->toBeInstanceOf(Post::class);
    expect($history[0]->title)->toEqual('Post: 3');
    expect($history[1])->toBeInstanceOf(Post::class);
    expect($history[1]->title)->toEqual('New Title');
});

it('doesnt archive $hidden attributes', function () {
    $post = new Post;
    $post->title = 'first';
    $post->secret = 'secrets';
    $post->save();

    $post->title = 'second';
    $post->secret = 'ssshhhh';
    $post->save();

    $post->title = 'third';
    $post->secret = 'not here';
    $post->save();

    $history = Post::first()->getHistory();

    expect($history[0]->title)->toEqual('first');
    expect($history[0]->secret)->toEqual(null);

    expect($history[1]->title)->toEqual('second');
    expect($history[1]->secret)->toEqual(null);

    // The final model in history is the current 'active' model
    expect($history[2]->title)->toEqual('third');
    expect($history[2]->secret)->toEqual('not here');
});


it('never archives when only hidden attributes change', function () {
    $post = new Post;
    $post->title = 'first';
    $post->content = '';
    $post->secret = 'this';
    $post->save();

    // first archive created
    $post->content = 'some content';
    $post->secret = 'shouldnt';
    $post->save();

    // second archive created
    $post->title = 'third';
    $post->content = 'a lot of content';
    $post->secret = 'be';
    $post->save();

    // No archivable changes detected...
    $post->secret = 'archived';
    $post->save();

    expect(Post::count())->toEqual(1);
    expect($post->archives()->count())->toEqual(2);
});
