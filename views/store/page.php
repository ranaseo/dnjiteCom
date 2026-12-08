<article class="max-w-3xl mx-auto card card-b">
  <h1 class="text-2xl font-semibold mb-4"><?= e($pg['title']) ?></h1>
  <div class="text-slate-700 leading-relaxed space-y-3"><?php foreach (preg_split("/\n\s*\n/", trim((string) $pg['body'])) ?: [] as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach; ?></div>
</article>
