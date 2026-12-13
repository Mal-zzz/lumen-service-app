<?php 

    namespace App\Models;

    use Illuminate\Database\Eloquent\Model;

    class Post extends Model 
    {

        // Post -> table name = posts
        // Custome table name :
        protected $table = 'posts';

        // define column name
        protected $fillable = array('title', 'content', 'status', 'user_id', 'image');

        public $timestamps = true;

        /** -----Relationship----- */
        /**
         * Get the user for the blog post.
         * ini untuk menghubungkan model User dengan Model Post
         */
        public function user()
        {
            return $this->belongsTo('App\Models\User');
        }

        /**
         * Get the comments for the blog post.
         */
        public function comments()
        {
            return $this->hasMany('App\Models\Comment');
        }

    }


    

?>