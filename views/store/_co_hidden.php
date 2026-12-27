  <script type="application/json" data-checkout-config><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
  <?php if ($askDistrict): ?><script type="application/json" data-geo><?= json_encode($districts, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>
  <input type="hidden" name="t" value="<?= (int) $formT ?>"><input type="hidden" name="sig" value="<?= e($formSig) ?>">
  <input type="hidden" name="device" value="" data-device><input type="hidden" name="again" value="<?= e($old['again'] ?? '') ?>" data-again>
  <div class="hidden" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
