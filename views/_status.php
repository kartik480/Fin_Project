<?php $tags = ['now' => ['t-passed', 'Working now'], 'partner' => ['t-warning', 'Needs a partner'], 'planned' => ['t-not_checked', 'Planned']]; ?>
<div class="scroll"><table class="status"><thead><tr><th>Service</th><th>What it covers</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as [$name, $what, $st]): ?><tr><th scope="row"><?= e($name) ?></th><td><?= e($what) ?></td><td><span class="tag <?= $tags[$st][0] ?>"><?= $tags[$st][1] ?></span></td></tr>
<?php endforeach ?></tbody></table></div>
