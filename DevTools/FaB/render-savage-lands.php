<?php
// Run at the repo root with php DevTools/FaB/render-savage-lands.php.
// Requires Imagick with WebP, the installed FaBSim card library and the fonts below.
if (PHP_SAPI !== 'cli') exit(1);
// Source print and illustrator as printed, followed by the art window (x, y, width, height).
$sources = [
    33 => ['feisty_locals_red', 'OUT207', 'Hilary Purnamasari', 83, 85, 278, 220],
    34 => ['riled_up_blue', 'AKO023', 'Sergey Averkin', 52, 91, 346, 274],
    35 => ['venomous_bite_blue', 'MST022', 'Ramza Ardyputra', 76, 130, 260, 207],
    36 => ['boneseer_skullcap', 'IAR038', 'Ramza Ardyputra', 55, 90, 340, 270],
    37 => ['destructive_deliberation_red', 'OUT204', 'Saad Irfan', 59, 90, 328, 260],
    38 => ['awakening_bellow_blue', 'WTR034', 'Raphael Masalimov', 67, 82, 315, 250],
    39 => ['arrogant_showboating_blue', 'SUP096', 'Vito Febrianno', 62, 86, 300, 238],
    40 => ['reckless_stampede_red', 'SUP127', 'Sebastian Giacobino', 59, 84, 300, 238],
    41 => ['rain_razors_yellow', 'EVR090', 'Lizhe Liang', 38, 66, 273, 217],
    42 => ['feral_instinct_yellow', 'OMN229', 'Phu Thieu', 73, 82, 304, 242],
    43 => ['over_flex_blue', 'ELE221', 'Isuardi Therianto', 81, 103, 283, 225],
    44 => ['boulder_drop_red', 'APS008', 'Raphael Pinna', 64, 94, 316, 251],
    45 => ['staunch_response_blue', 'WTR053', 'Nikolai Maslakov', 64, 84, 316, 251],
    46 => ['scowling_flesh_bag', 'DTD200', 'Tanapon Wachirakul', 49, 88, 350, 278],
    47 => ['wage_might_blue', 'HVY151', 'Septimius Ferdian', 70, 85, 310, 246],
    48 => ['clearing_bellow_blue', 'RVD025', 'Stanislav Sherbakov', 62, 82, 325, 258],
];
$world = json_decode(file_get_contents('FaBSim/Roguelike/World.json'), true, 64, JSON_THROW_ON_ERROR);
$fonts = getenv('FAB_CARD_FONTS') ?: 'C:/Windows/Fonts';
const SCALE = 2;
function canvas($width, $height, $color) {
    $image = new Imagick();
    $image->newImage($width * SCALE, $height * SCALE, $color, 'png');
    return $image;
}
function polygon($image, $points, $color) {
    $d = new ImagickDraw();
    $d->setFillColor($color);
    $coords = [];
    foreach (explode(' ', $points) as $pair) {
        [$x, $y] = explode(',', $pair);
        $coords[] = ['x' => SCALE * $x, 'y' => SCALE * $y];
    }
    $d->polygon($coords);
    $image->drawImage($d);
}
function lettering($font, $size, $color = '#201610') {
    global $fonts;
    $d = new ImagickDraw();
    $d->setFont("$fonts/$font.ttf");
    $d->setFontSize(SCALE * $size);
    $d->setFillColor($color);
    return $d;
}
function widthOf($im, $d, $text) {
    return $im->queryFontMetrics($d, $text)['textWidth'] / SCALE;
}
function label($im, $text, $x, $y, $max, $size, $font = 'pala', $color = '#180f08') {
    do {
        $d = lettering($font, $size, $color);
        $width = widthOf($im, $d, $text);
        $size -= .5;
    } while ($width > $max);
    $im->annotateImage($d, ($x - $width / 2) * SCALE, $y * SCALE, 0, $text);
}
function rulesBox($im, $text) {
    $paragraphs = preg_split('/ (?=Dusk —|Your first attack of the game|Your first attack to hit|Whenever the crowd|If an opposing|If you start your|Rockslide —|Clash of Might|If the attack hits|Cast Bones reveals|Lose 1 intellect)/u', $text);
    for ($size = 18; $size >= 13; $size -= .5) {
        $d = lettering('BOOKOS', $size);
        $lines = [];
        $height = 0;
        foreach ($paragraphs as $para) {
            if ($height) $height += 5;
            $line = '';
            foreach (explode(' ', $para) as $word) {
                if ($line && widthOf($im, $d, "$line $word") > 344) {
                    $lines[] = [$line, $height];
                    $height += $size * 1.13;
                    $line = '';
                }
                $line = ltrim("$line $word");
            }
            $lines[] = [$line, $height];
            $height += $size * 1.13;
        }
        if ($height <= 144) break;
    }
    if ($size < 13) throw new RuntimeException("Overflow: $text");
    foreach ($lines as [$line, $dy]) {
        $x = 53;
        $y = 475 - $height / 2 + $dy + $size * .85;
        $im->annotateImage($d, SCALE*$x, SCALE*$y, 0, $line);
    }
    return $size;
}
// Window contours follow the first-act borders, including the overhanging corner ornaments.
$frames = [
    'wild' => [1, '109,79 341,79 358,90 371,90 380,108 400,123 402,148 411,164 411,195 405,213 411,239 407,265 412,295 405,326 404,343 392,351 386,365 367,374 347,381 306,378 274,375 245,380 208,379 181,375 144,379 104,380 74,374 58,356 45,341 38,311 41,279 37,250 42,207 38,165 45,146 48,123 68,109 80,94 93,90',
        '65,390 110,388 173,386 229,391 285,386 379,393 407,430 415,501 389,540 334,552 105,552 61,540 34,498 42,427'],
    'leaf' => [23, '113,85 123,78 327,78 340,86 357,93 393,112 402,142 413,169 408,206 414,239 409,286 401,314 392,350 383,377 357,380 311,376 274,376 225,380 177,376 125,380 67,378 57,350 48,315 40,281 36,253 42,225 37,189 43,159 52,122 83,100',
        '35,411 79,390 125,388 168,381 225,390 278,381 360,389 414,410 414,548 353,561 332,555 116,555 94,561 35,547'],
    'web' => [14, '100,79 350,79 371,99 395,106 409,152 410,192 407,238 411,289 403,318 405,354 385,369 360,373 336,373 320,381 211,385 159,379 116,379 61,370 48,355 41,320 46,287 39,241 44,211 39,168 48,135 66,111',
        '53,392 140,392 178,397 300,392 378,385 405,397 413,549 395,556 320,554 166,554 60,557 36,544 39,422'],
    'arcane' => [28, '76,90 150,78 301,78 378,90 390,118 409,142 410,204 417,227 410,263 409,316 396,354 388,379 62,379 49,350 41,314 37,257 31,228 41,194 40,141 60,115',
        '54,391 395,391 413,411 414,530 392,554 57,554 37,532 38,411']
];
foreach ($sources as $number => [$source, $printing, $artist, $x, $y, $width, $height]) {
    $id = sprintf('rogue%03d', $number);
    $enemy = $world['opponents'][$id];
    $style = match ($enemy['class']) {
        'Guardian', 'Ranger' => 'leaf',
        'Assassin' => 'web',
        'Wizard', 'Illusionist' => 'arcane',
        default => 'wild'
    };
    [$base, $window, $box] = $frames[$style];
    $card = new Imagick(sprintf('FaBSim/WebpImages/rogue%03d.webp', $base));
    $card->resizeImage(450*SCALE, 628*SCALE, Imagick::FILTER_LANCZOS, 1);
    $print = new Imagick("FaBSim/WebpImages/$source.webp");
    $art = clone $print;
    $art->cropImage($width, $height, $x, $y);
    $art->setImagePage(0,0,0,0);
    $art->transformImageColorspace(Imagick::COLORSPACE_SRGB);
    $art->resizeImage(390*SCALE, 310*SCALE, Imagick::FILTER_LANCZOS, 1);
    $art->setImagePage(0,0,0,0);
    $layer = canvas(450,628,'transparent');
    $layer->compositeImage($art, Imagick::COMPOSITE_OVER, 30*SCALE, 77*SCALE);
    $mask = canvas(450,628,'transparent');
    polygon($mask, $window, 'white');
    $layer->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
    $card->compositeImage($layer, Imagick::COMPOSITE_OVER, 0, 0);
    $paper = $style === 'leaf' ? '#eee9da' : '#f3ead9';
    // Lay down clean type areas so no lettering or original credits survive.
    $titleWidth = $style === 'web' ? 244 : 292;
    $left = 225 - $titleWidth/2;
    $right = 450 - $left;
    polygon($card, "$left,32 $right,32 $right,69 $left,69", $paper);
    polygon($card, '121,562 329,562 336,572 329,584 121,584 114,573', $paper);
    polygon($card, '79,571 93,571 101,585 94,598 74,598 76,579', $paper);
    polygon($card, '355,570 376,570 376,597 354,597 345,585', $paper);
    polygon($card, '112,593 336,593 343,610 108,610', '#030303');
    $panel = canvas(450,628,'transparent');
    polygon($panel, $box, '#f5eddf');
    $ghost = clone $art;
    $ghost->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
    $ghost->evaluateImage(Imagick::EVALUATE_MULTIPLY, .105, Imagick::CHANNEL_ALPHA);
    $panel->compositeImage($ghost, Imagick::COMPOSITE_SRCATOP, 30*SCALE, 331*SCALE);
    $card->compositeImage($panel, Imagick::COMPOSITE_OVER, 0, 0);
    label($card, $enemy['name'], 225, 59, $titleWidth-1, 26);
    $type = implode(' ', [...($enemy['traits'] ?? []), $enemy['class'], $enemy['class'] === 'Generic' ? 'Enemy' : 'Hero']);
    label($card, $type, 225, 579, 211, 16);
    label($card, $enemy['intellect'], 86, 592, 18, 21);
    label($card, $enemy['health'], 364, 592, 25, 21);
    label($card, sprintf('RGE%03d   Artist: %s', $number, $artist), 225, 604, 219, 10, 'arialbd', '#ffffff');
    $size = rulesBox($card, $enemy['rules']);
    echo "$id  $printing  $size px  $type\n";
    $card->resizeImage(450,628,Imagick::FILTER_LANCZOS,1);
    $portrait = clone $card;
    // The 160% zoom on circular map markers hides the outer animals in these group scenes.
    $focus = match ($number) {
        34 => [58, 167, 183, 146],
        41 => [38, 78, 174, 138],
        default => null
    };
    if ($focus) {
        [$x, $y, $w, $h] = $focus;
        $print->cropImage($w, $h, $x, $y);
        $print->setImagePage(0,0,0,0);
        $print->resizeImage(390,310,Imagick::FILTER_LANCZOS,1);
        $mapArt = new Imagick();
        $mapArt->newImage(450,628,'transparent','png');
        $mapArt->compositeImage($print, Imagick::COMPOSITE_OVER, 30, 77);
        $mask->resizeImage(450,628,Imagick::FILTER_LANCZOS,1);
        $mapArt->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
        $portrait->compositeImage($mapArt, Imagick::COMPOSITE_OVER, 0, 0);
    }
    $portrait->cropImage(450,380,0,0);
    $portrait->setImageBackgroundColor('black');
    $footer = clone $card;
    $footer->cropImage(450,70,0,550);
    $footer->setImagePage(0,0,0,0);
    $portrait->extentImage(450,450,0,0);
    $portrait->compositeImage($footer,Imagick::COMPOSITE_OVER,0,380);
    foreach (['WebpImages'=>$card,'concat'=>$portrait] as $dir=>$im) {
        $im->stripImage();
        $im->setImageFormat('webp');
        $im->setImageCompressionQuality(95);
        $im->writeImage("FaBSim/$dir/$id.webp");
    }
}
