<?php
/** অর্ডার ফর্মের হিসাব (চেকআউট ও ল্যান্ডিং পেজ) */
use App\Services\CheckoutRules;
$free = (float) $s['store_free_delivery_over'];
$flat = $s['store_delivery_mode'] === 'flat';
$askDistrict = !$flat && $s['store_ask_district'] === '1';
$area = $old['area'] ?? '';
$methods = array_filter(['bkash' => $s['store_bkash'], 'nagad' => $s['store_nagad']]);
$advOn = $s['store_adv_mode'] !== 'off' && $methods;
$inside = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $s['store_inside_thanas']) ?: [])));
$cfg = [
    'mode' => $flat ? 'flat' : ($askDistrict ? 'district' : 'radio'),
    'inside' => (float) $s['store_delivery_inside'], 'outside' => (float) $s['store_delivery_outside'], 'flat' => (float) $s['store_delivery_flat'], 'freeOver' => $free,
    'insideDistrict' => $s['store_inside_district'], 'insideThanas' => $inside,
    'adv' => $advOn ? ['mode' => $s['store_adv_mode'], 'fixed' => (float) $s['store_adv_fixed'], 'scope' => $s['store_adv_scope']] : null,
];
$noteLabel = $s['store_note_label'] ?: 'নোট';
?>
