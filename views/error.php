<section class="wrap narrow"><h1><?= e($title) ?></h1><p class="lead"><?= e($message) ?></p><p><a href="<?= Auth::user() ? '/app' : '/' ?>">Go to the start page</a></p></section>
