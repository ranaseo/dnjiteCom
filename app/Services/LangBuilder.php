<?php
declare(strict_types=1);

namespace App\Services;

/**
 * প্যানেলের ইংরেজি ভার্সন বানায় (php bin/console lang:build)।
 * views/*.php-এর স্থির লেখা app/Data/lang_en.php দিয়ে অনুবাদ করে views/_en/-এ রাখে, app.js → app.en.js।
 * ডেটাবেস থেকে আসা তথ্য (গ্রাহকের নাম, ঠিকানা, পণ্য) এখানে আসেই না, তাই ভুলে অনুবাদ হওয়ার সুযোগ নেই।
 */
final class LangBuilder
{
    private const BN = '/[\x{0980}-\x{09E5}\x{09F0}\x{09F1}\x{09F4}-\x{09FF}]/u'; // অঙ্ক আর ৳ বাদে বাংলা অক্ষর
    /** দোকানের কাস্টমার-পাতা আর ছাপার লেবেল বাংলাতেই থাকে */
    private const SKIP = '#^(_en/|legal/|courier/labels|store/(?!admin/))#';

    /** যেসব অ্যাট্রিবিউট মানুষ পড়ে */
    private const SHOWN = ['title', 'aria-label', 'placeholder', 'data-confirm', 'alt'];

    /** @var array<string,string> */
    private array $dict;
    /** @var array<string,string> না-পাওয়া লেখা => ফাইল */
    public array $missing = [];
    private string $file = '';

    public function __construct(?array $dict = null)
    {
        if ($dict === null) {
            $d = require self::dictFile();
            $dict = $d['views'] + $d['app'];
        }
        $this->dict = $dict;
    }

    public static function dictFile(): string
    {
        return BASE_PATH . '/app/Data/lang_en.php';
    }

    /** @return array<string,string> আউটপুট ফাইল => কনটেন্ট */
    public function build(): array
    {
        $out = [];
        $base = BASE_PATH . '/views/';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        $files = [];
        foreach ($it as $f) {
            $rel = substr((string) $f, strlen($base));
            if (str_ends_with($rel, '.php') && !preg_match(self::SKIP, $rel)) {
                $files[] = $rel;
            }
        }
        sort($files);
        foreach ($files as $rel) {
            $this->file = 'views/' . $rel;
            $out['views/_en/' . $rel] = str_replace('<html lang="bn">', '<html lang="en">', $this->view((string) file_get_contents($base . $rel)));
        }
        $this->file = 'app.js';
        $js = $this->script((string) file_get_contents(BASE_PATH . '/public/assets/app.js'));
        // ইংরেজিতে সংখ্যা ইংরেজিই থাকে
        $out['public/assets/app.en.js'] = (string) preg_replace('/const bn = \(v\) => [^\n]+/u', 'const bn = (v) => String(v);', $js, 1);
        return $out;
    }

    private function t(string $s): string
    {
        if (!preg_match(self::BN, $s)) {
            return self::digits($s);
        }
        preg_match('/^(\s*)(.*?)(\s*)$/su', $s, $m);
        $key = (string) preg_replace('/\s+/u', ' ', $m[2]);
        // একই শব্দের আলাদা অর্থ হলে "orders/index|হোল্ড" => "Hold" দিয়ে শুধু ওই পাতায় বদলানো যায়
        $local = preg_replace('#^views/|\.php$#', '', $this->file) . '|' . $key;
        $tr = $this->dict[$local] ?? $this->dict[$key] ?? null;
        if ($tr === null) {
            $this->missing[$key] ??= $this->file;
            return $s;
        }
        return $m[1] . $tr . $m[3];
    }

    private static function digits(string $s): string
    {
        return strtr($s, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    private function phpString(string $lit): string
    {
        $q = $lit[0];
        $raw = $q === "'" ? strtr(substr($lit, 1, -1), ["\\'" => "'", '\\\\' => '\\']) : substr($lit, 1, -1);
        $parts = preg_split('/(<[^>]*>)/', $raw, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $p) {
            if ($i % 2 === 0) {
                $parts[$i] = $this->t($p);
            }
        }
        $tr = implode('', $parts);
        if ($tr === $raw) {
            return $lit;
        }
        return $q === "'" ? "'" . strtr($tr, ['\\' => '\\\\', "'" => "\\'"]) . "'" : '"' . $tr . '"';
    }

    private function view(string $src): string
    {
        $out = '';
        $state = 'text'; // text | tag | attr | script | style
        $quote = '';
        $attr = '';
        $this->tag = '';
        $tokens = token_get_all($src);
        foreach ($tokens as $i => $t) {
            [$id, $txt] = is_array($t) ? $t : [0, $t];
            if ($id === T_INLINE_HTML) {
                $out .= $this->html($txt, $state, $quote, $attr);
            } elseif ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE) {
                // ফর্মের ঘরের মান (value="", textarea) যেমন আছে তেমন — নইলে অনুবাদটাই সেভ হয়ে যেত
                $isValue = $state === 'textarea' || ($state === 'attr' && !in_array($attr, self::SHOWN, true));
                $out .= $isValue ? $txt : ($id === T_CONSTANT_ENCAPSED_STRING ? $this->phpString($txt) : $this->t($txt));
            } elseif ($id === T_STRING && $txt === 'e' && $this->nextIsParen($tokens, $i)
                && ($state === 'text' || ($state === 'attr' && in_array($attr, self::SHOWN, true)))) {
                // দেখানোর লেখা (value="", textarea, URL নয়) — লেবেল হলে অনুবাদ হয়, ব্যবহারকারীর তথ্য যেমন আছে তেমন
                $out .= 'te';
            } else {
                $out .= $txt;
            }
        }
        return $out;
    }

    private function nextIsParen(array $tokens, int $i): bool
    {
        $prev = $tokens[$i - 1] ?? null;
        if (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
            return false;
        }
        return ($tokens[$i + 1] ?? null) === '(';
    }

    private function html(string $s, string &$state, string &$quote, string &$attr): string
    {
        $out = '';
        while ($s !== '') {
            if ($state === 'text' || $state === 'textarea') {
                $p = strpos($s, '<');
                $chunk = $p === false ? $s : substr($s, 0, $p);
                $out .= $state === 'text' ? $this->t($chunk) : $chunk;
                if ($p === false) {
                    break;
                }
                $s = substr($s, $p);
                if (str_starts_with($s, '<!--') && ($e = strpos($s, '-->')) !== false) {
                    $out .= substr($s, 0, $e + 3);
                    $s = substr($s, $e + 3);
                    continue;
                }
                preg_match('#^</?([a-zA-Z0-9]*)#', $s, $m);
                $out .= $m[0] === '' ? '<' : $m[0];
                $s = substr($s, max(1, strlen($m[0])));
                $this->tag = str_starts_with($m[0], '</') ? '' : strtolower($m[1]);
                $state = 'tag';
            } elseif ($state === 'tag') {
                if (!preg_match('/["\'>]/', $s, $m, PREG_OFFSET_CAPTURE)) {
                    $out .= $s;
                    break;
                }
                [$c, $p] = $m[0];
                $head = substr($s, 0, $p);
                $out .= $head . $c;
                $s = substr($s, $p + 1);
                if ($c === '>') {
                    $state = in_array($this->tag, ['script', 'style', 'textarea'], true) ? $this->tag : 'text';
                } else {
                    $quote = $c;
                    $attr = preg_match('/([a-zA-Z:-]+)=$/', $head, $a) ? strtolower($a[1]) : '';
                    $state = 'attr';
                }
            } elseif ($state === 'attr') {
                $p = strpos($s, $quote);
                $chunk = $p === false ? $s : substr($s, 0, $p);
                $out .= in_array($attr, self::SHOWN, true) ? $this->t($chunk) : $chunk;
                if ($p === false) {
                    break;
                }
                $out .= $quote;
                $s = substr($s, $p + 1);
                $state = 'tag';
            } else { // script | style
                $p = strpos($s, '</' . $state);
                $chunk = $p === false ? $s : substr($s, 0, $p);
                $out .= $state === 'script' ? $this->script($chunk) : $chunk;
                if ($p === false) {
                    break;
                }
                $s = substr($s, $p);
                $state = 'text';
            }
        }
        return $out;
    }

    /** @return string[] ডিস্কে যা আছে তার সাথে মেলে না এমন ফাইল; $write দিলে লিখে ফেলে */
    public function sync(bool $write): array
    {
        $changed = [];
        $built = $this->build();
        foreach ($built as $rel => $code) {
            $path = BASE_PATH . '/' . $rel;
            if (!is_file($path) || file_get_contents($path) !== $code) {
                $changed[] = $rel;
                if ($write) {
                    is_dir(dirname($path)) || mkdir(dirname($path), 0755, true);
                    file_put_contents($path, $code);
                }
            }
        }
        return $changed;
    }

    private string $tag = '';

    /** JS: '…', "…" আর `…${x}…` স্ট্রিংয়ের বাংলা অংশ */
    private function script(string $js): string
    {
        return (string) preg_replace_callback('~//[^\n]*|/\*.*?\*/|\'(?:[^\'\\\\\n]|\\\\.)*\'|"(?:[^"\\\\\n]|\\\\.)*"|`(?:[^`\\\\]|\\\\.)*`~su', function ($m) {
            $s = $m[0];
            if ($s[0] === '/' || !preg_match(self::BN, $s)) {
                return $s;
            }
            $q = $s[0];
            $body = substr($s, 1, -1);
            $parts = preg_split('/(\$\{(?:[^{}]|\{[^{}]*\})*\}|<[^>]*>)/u', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($parts as $i => $p) {
                if ($i % 2 === 0) {
                    $parts[$i] = $q === '`' ? $this->t($p) : str_replace($q, '\\' . $q, $this->t($p));
                } elseif (str_starts_with($p, '${')) {
                    $parts[$i] = '${' . $this->script(substr($p, 2, -1)) . '}';
                }
            }
            return $q . implode('', $parts) . $q;
        }, $js);
    }
}
