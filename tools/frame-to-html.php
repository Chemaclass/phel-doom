<?php
// ANSI (SGR 256-color + CUP cursor positioning) -> standalone HTML.
// Emulates a terminal cell grid so overlays drawn via \e[r;cH land right.
//
// Usage: php tools/frame-to-html.php COLS ROWS < frame.ans > frame.html
//        tools/frame-shot.sh <script.phel> <out.png>   (the whole pipeline)
//
// Why this is tracked: docs/rendering.md makes visual claims on nearly
// every feature - the message line clears the minimap, the telegraph sits
// above the head, the reticle turns red on a target - and until this file
// moved out of an untracked scratch directory there was no way to CHECK
// any of them from a clean clone. The test suite pins bytes and hashes;
// this pins what the bytes look like.

$COLS = (int)($argv[1] ?? 160);
$ROWS = (int)($argv[2] ?? 40);

function xterm256(int $n): string {
    static $basic = [
        [0,0,0],[205,0,0],[0,205,0],[205,205,0],[0,0,238],[205,0,205],[0,205,205],[229,229,229],
        [127,127,127],[255,0,0],[0,255,0],[255,255,0],[92,92,255],[255,0,255],[0,255,255],[255,255,255],
    ];
    if ($n < 16) { [$r,$g,$b] = $basic[$n]; }
    elseif ($n < 232) {
        $n -= 16;
        $steps = [0,95,135,175,215,255];
        $r = $steps[intdiv($n,36)]; $g = $steps[intdiv($n,6)%6]; $b = $steps[$n%6];
    } else {
        $v = 8 + ($n - 232) * 10; $r = $g = $b = $v;
    }
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

// Dim text: halfway between its colour and the background.
function dimmed(string $fg, string $bg): string {
    [$r, $g, $b] = array_map(static fn(int $i): int => intdiv(hexdec(substr($fg, $i, 2)) + hexdec(substr($bg, $i, 2)), 2), [1, 3, 5]);
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

const DEFAULT_FG = '#d8d8d8';
const DEFAULT_BG = '#000000';

$input = stream_get_contents(STDIN);

// grid[r][c] = [glyph, fg, bg, bold]
$grid = array_fill(0, $ROWS, array_fill(0, $COLS, [' ', DEFAULT_FG, DEFAULT_BG, false]));
$row = 0; $col = 0;
$fg = null; $bg = null; $bold = $dim = $reverse = false;

$tokens = preg_split('/(\e\[[0-9;]*[mHJKABCD])/u', $input, -1, PREG_SPLIT_DELIM_CAPTURE);
foreach ($tokens as $tok) {
    if ($tok === '') continue;
    if (preg_match('/^\e\[([0-9;]*)([mHJKABCD])$/', $tok, $m)) {
        if ($m[2] === 'm') {
            $codes = $m[1] === '' ? [0] : array_map('intval', explode(';', $m[1]));
            for ($i = 0; $i < count($codes); $i++) {
                $c = $codes[$i];
                if ($c === 0) { $fg = $bg = null; $bold = $dim = $reverse = false; }
                elseif ($c === 1) { $bold = true; }
                elseif ($c === 2) { $dim = true; }
                elseif ($c === 7) { $reverse = true; }
                elseif ($c === 22) { $bold = $dim = false; }
                elseif ($c === 27) { $reverse = false; }
                elseif ($c === 39) { $fg = null; }
                elseif ($c === 49) { $bg = null; }
                elseif ($c === 38 && ($codes[$i+1] ?? 0) === 5) { $fg = xterm256($codes[$i+2]); $i += 2; }
                elseif ($c === 48 && ($codes[$i+1] ?? 0) === 5) { $bg = xterm256($codes[$i+2]); $i += 2; }
                elseif ($c === 38 && ($codes[$i+1] ?? 0) === 2) { $fg = sprintf('#%02x%02x%02x', $codes[$i+2] ?? 0, $codes[$i+3] ?? 0, $codes[$i+4] ?? 0); $i += 4; }
                elseif ($c === 48 && ($codes[$i+1] ?? 0) === 2) { $bg = sprintf('#%02x%02x%02x', $codes[$i+2] ?? 0, $codes[$i+3] ?? 0, $codes[$i+4] ?? 0); $i += 4; }
                elseif ($c >= 30 && $c <= 37) { $fg = xterm256($c - 30); }
                elseif ($c >= 90 && $c <= 97) { $fg = xterm256($c - 90 + 8); }
                elseif ($c >= 40 && $c <= 47) { $bg = xterm256($c - 40); }
                elseif ($c >= 100 && $c <= 107) { $bg = xterm256($c - 100 + 8); }
            }
        } elseif ($m[2] === 'H') {
            $p = $m[1] === '' ? [1,1] : array_map('intval', explode(';', $m[1] . ';1'));
            $row = max(0, ($p[0] ?? 1) - 1);
            $col = max(0, ($p[1] ?? 1) - 1);
        }
        elseif ($m[2] === 'C') { $col += max(1, (int)$m[1]); }
        elseif ($m[2] === 'D') { $col -= max(1, (int)$m[1]); if ($col < 0) $col = 0; }
        elseif ($m[2] === 'A') { $row -= max(1, (int)$m[1]); if ($row < 0) $row = 0; }
        elseif ($m[2] === 'B') { $row += max(1, (int)$m[1]); }
        // J/K (clears) ignored: frame paints every cell it owns.
        continue;
    }
    $len = mb_strlen($tok, 'UTF-8');
    for ($i = 0; $i < $len; $i++) {
        $ch = mb_substr($tok, $i, 1, 'UTF-8');
        if ($ch === "\n") { $row++; $col = 0; continue; }
        if ($ch === "\r") { $col = 0; continue; }
        if ($row < $ROWS && $col < $COLS) {
            $ink = $fg ?? DEFAULT_FG;
            $paper = $bg ?? DEFAULT_BG;
            if ($reverse) { [$ink, $paper] = [$paper, $ink]; }
            $grid[$row][$col] = [$ch, $dim ? dimmed($ink, $paper) : $ink, $paper, $bold];
        }
        $col++;
    }
}

const CELL_W = 8;
const CELL_H = 15;

// Which quarters of the cell a block glyph fills: TL 8, TR 4, BL 2, BR 1.
$quarters = array_flip(mb_str_split(' ▗▖▄▝▐▞▟▘▚▌▙▀▜▛█'));

// Blocks are drawn as colours, not with the font: that is what iTerm2, kitty,
// WezTerm and Ghostty do, and a font leaves hairlines between cells.
$paint = static function (int $mask, string $fg, string $bg): string {
    [$tl, $tr, $bl, $br] = array_map(static fn(int $bit): string => ($mask & $bit) !== 0 ? $fg : $bg, [8, 4, 2, 1]);
    if ($tl === $tr && $bl === $br) {
        return $tl === $bl ? $tl : "linear-gradient($tl 50%,$bl 0)";
    }

    return "linear-gradient(90deg,$tl 50%,$tr 0) 0 0/100% 50% no-repeat,linear-gradient(90deg,$bl 50%,$br 0) 0 100%/100% 50% no-repeat";
};

// Every run of like cells becomes one box of a fixed size, so nothing drifts
// when a glyph comes from another font.
$html = '';
foreach ($grid as $cells) {
    $boxes = [];
    foreach ($cells as [$ch, $fg, $bg, $bold]) {
        $mask = $quarters[$ch] ?? null;
        $style = $mask === null
            ? "color:$fg;background:$bg" . ($bold ? ';font-weight:bold' : '')
            : 'background:' . $paint($mask, $fg, $bg);
        $text = $mask === null ? $ch : '';
        // Left and right halves would stretch over a run, and a glyph outside
        // ASCII can be wider than its cell.
        $single = str_contains($style, '90deg') || \strlen($text) > 1;
        $last = array_key_last($boxes);
        if ($last !== null && !$single && $boxes[$last]['style'] === $style && $boxes[$last]['open'] && ($boxes[$last]['text'] === '') === ($text === '')) {
            $boxes[$last]['text'] .= $text;
            ++$boxes[$last]['cells'];
            continue;
        }
        $boxes[] = ['style' => $style, 'text' => $text, 'cells' => 1, 'open' => !$single];
    }
    $row = '';
    foreach ($boxes as $box) {
        $row .= sprintf('<i style="width:%dpx;%s">%s</i>', $box['cells'] * CELL_W, $box['style'], htmlspecialchars($box['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
    $html .= "<div>$row</div>\n";
}

$width = $COLS * CELL_W;
$cellWidth = CELL_W;
$cellHeight = CELL_H;
echo <<<HTML
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
html,body{margin:0;padding:0;background:#000}
body{width:{$width}px;font:13px/{$cellHeight}px "Menlo","DejaVu Sans Mono",monospace;letter-spacing:calc({$cellWidth}px - 1ch)}
div{height:{$cellHeight}px;white-space:pre;display:flex}
i{height:{$cellHeight}px;font-style:normal;flex:none}
</style></head><body>$html</body></html>
HTML;
