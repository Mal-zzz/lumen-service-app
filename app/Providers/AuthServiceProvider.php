<?php

namespace App\Providers;

// use App\Models\User;
// use Illuminate\Support\Facades\Gate;

// use Illuminate\Support\ServiceProvider;
// use Illuminate\Support\Facades\Auth;
// use PHPOpenSourceSaver\JWTAuth\JWTGuard;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Boot the authentication services for the application.
     *
     * @return void
     */
    public function boot()
    {
        // Here you may define how you wish users to be authenticated for your Lumen
        // application. The callback which receives the incoming request instance
        // should return either a User instance or null. You're free to obtain
        // the User instance via an API token or any other method necessary.

        // $this->app['auth']->viaRequest('api', function ($request) {
        //     if ($request->input('api_token')) {
        //         return User::where('api_token', $request->input('api_token'))->first();
        //     }
        // });


        // Auth::extend('jwt', function ($app, $name, array $config) {
        //     $guard = new JWTGuard(
        //         $app['tymon.jwt'] ?? $app['PHPOpenSourceSaver\JWTAuth\JWT'],
        //         Auth::createUserProvider($config['provider']),
        //         $app['request']
        //     );

        //     $app->refresh('request', $guard, 'setRequest');

        //     return $guard;
        // });

        /**
         * Register policy
         */

        // Read all posts: hanya editor & admin (reader memakai endpoint /public)
        Gate::define('read-post', function (User $user) {
            return $user->role == 'editor' || $user->role == 'admin';
        });

        // Create post: editor & admin
        Gate::define('create-post', function (User $user) {
            return $user->role == 'editor' || $user->role == 'admin';
        });

        // Read detail post: admin semua post, editor hanya post miliknya
        Gate::define('show-post', function (User $user, Post $post) {
            if ($user->role == 'admin') {
                return true;
            } elseif ($user->role == 'editor') {
                return $post->user_id == $user->id;
            }
            return false;
        });

        // Update post: admin semua post, editor hanya post miliknya
        Gate::define('update-post', function (User $user, Post $post) {
            if ($user->role == 'admin') {
                return true;
            } elseif ($user->role == 'editor') {
                return $post->user_id == $user->id;
            }
            return false;
        });

        // Delete post: admin semua post, editor hanya post miliknya
        Gate::define('delete-post', function (User $user, Post $post) {
            if ($user->role == 'admin') {
                return true;
            } elseif ($user->role == 'editor') {
                return $post->user_id == $user->id;
            }
            return false;
        });

        /** Register policy End */
    }
}
