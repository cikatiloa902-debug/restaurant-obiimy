<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/analytics.php';

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true
]);

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

$currentUser = currentUser();

if (!$currentUser) {
    header('Location: /login.php', true, 303);
    exit;
}

if ($currentUser['role'] !== 'admin') {
    require __DIR__ . '/../src/forbidden.php';
    exit;
}

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$error = false;
$data = null;

try {
    if (!is_string($from) || !is_string($to)) {
        throw new InvalidArgumentException();
    }

    $data = getAnalytics($from, $to);
} catch (InvalidArgumentException $e) {
    $error = true;
    $from = is_string($from) ? $from : '';
    $to = is_string($to) ? $to : '';
}

$today = new DateTimeImmutable('today', new DateTimeZone('Europe/Kyiv'));
$channels = ['cash'=>'Готівка','card'=>'Картка','archive'=>'Архів · спосіб невідомий'];
if ($data !== null) {
    $booked = array_sum(array_column($data['tables'],'booked'));
    $active = array_sum(array_column($data['tables'],'total'));
    $done = array_sum(array_column($data['tables'],'done'));
    $earned = array_sum(array_column($data['methods'],'earned')) / 100;
    $spent = array_sum(array_column($data['methods'],'spent')) / 100;
    $peak = max(array_merge([1],array_column($data['dailyRevenue'],'revenue')));
}

// CSV_EXPORT_ANALYTICS
if (($_GET['export'] ?? '') === 'csv') {

    if ($error || !is_array($data)) {
        http_response_code(400);
        exit('Invalid date range.');
    }

    $filename = 'restaurant_revenue_'
        . ($from !== '' ? $from : 'start')
        . '_'
        . ($to !== '' ? $to : 'all')
        . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');

    fwrite($out, "\xEF\xBB\xBF");

    $writeRow = static function (array $row) use ($out): void {
        fputcsv($out, $row, ';', '"', '', "\r\n");
    };

    $writeRow([
        'Дата',
        'Кількість оплат',
        'Сума, грн'
    ]);

    foreach ($data['dailyRevenue'] as $row) {

        $date = date(
            'd.m.Y',
            strtotime($row['transaction_date'])
        );

        $writeRow([
            $date,
            (int)$row['payment_count'],
            number_format((float)$row['revenue'], 2, ',', '')
        ]);
    }

    $writeRow([
        'Разом',
        (int)$data['payments']['payment_count'],
        number_format(
            (float)$data['payments']['revenue'],
            2,
            ',',
            ''
        )
    ]);

    $writeRow([]);
    $writeRow(['Період', $from ?: 'Початок', $to ?: 'Без обмежень']);
    $writeRow(['Спосіб','Оплат','Сума, грн','Кешбек, грн','Бонусами, грн']);
    foreach ($data['methods'] as $m) {
        $writeRow([$channels[$m['channel']],$m['n'],number_format((float)$m['revenue'],2,',',''),
            number_format($m['earned']/100,2,',',''),number_format($m['spent']/100,2,',','')]);
    }
    foreach (['topFood'=>'Страви й комплекси','topDrinks'=>'Напої'] as $key=>$caption) {
        $writeRow([$caption,'Порцій']);
        foreach ($data[$key] as $line) {
            $name = (string)$line['name'];
            if (preg_match('/^\s*[=+@-]/u',$name)) $name = "'".$name;
            $writeRow([$name,$line['total']]);
        }
    }
    $writeRow(['Столик','Бронювань','Без скасованих','Завершено']);
    foreach ($data['tables'] as $r) {
        $writeRow([(int)$r['table_number'],$r['booked'],$r['total'],$r['done']]);
    }

    if (fclose($out)) {
        try {
            require_once __DIR__ . '/../src/audit.php';

            logAudit(
                db(),
                $currentUser,
                'export',
                'analytics'
            );

        } catch (Throwable $e) {
            error_log('CSV export audit failed.');
        }
    }
    exit;
}

function analyticsMoney($value): string
{
    return number_format((float)$value, 2, ',', ' ');
}
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Аналітика | Обійми</title>
    <link rel="stylesheet" href="/style.css?v=rgr1">
    <style>
        .analytics {
            max-width:1120px;
            margin:32px auto;
            padding:0 16px;
        }
        .analytics-top {
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:15px;
            flex-wrap:wrap;
            margin-bottom:25px;
        }
        .analytics h1 {
            color:#214b39;
            font-family:Georgia,serif;
            font-size:38px;
            margin:12px 0;
        }
        .analytics h2 {
            color:#214b39;
            font-size:21px;
            margin:26px 0 14px;
        }
        .analytics .grid {
            display:grid;
            grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
            gap:16px;
            margin-bottom:20px;
        }
        .analytics .stat {
            background:white;
            padding:20px;
            border:1px solid #dfe5df;
            border-radius:14px;
            box-shadow:0 4px 12px #214b3908;
            border-top:4px solid #287052;
        }
        .analytics .stat span {
            display:block;
            color:#606b64;
            font-size:14px;
            margin-bottom:10px;
        }
        .analytics .stat strong {
            font-size:26px;
            color:#214b39;
        }
        .analytics .blue {
            border-top-color:#2868c7;
        }
        .analytics .orange {
            border-top-color:#d97706;
        }
        .analytics .red {
            border-top-color:#c7394d;
        }
        .analytics .box {
            background:white;
            border:1px solid #dfe5df;
            border-radius:14px;
            overflow:auto;
            margin-bottom:20px;
            min-width:0;
        }
        .analytics .box h2 {
            margin:0;
            padding:18px;
            font-size:18px;
        }
        .analytics .tables {
            display:grid;
            grid-template-columns:repeat(auto-fit,minmax(280px,1fr));
            gap:16px;
        }
        .analytics table {
            width:100%;
            border-collapse:collapse;
        }
        .analytics th,
        .analytics td {
            padding:13px 16px;
            text-align:left;
            border-bottom:1px solid #e6e9e5;
        }
        .analytics th {
            background:#eef1ec;
        }
        .analytics .filters {
            display:flex;
            align-items:end;
            flex-wrap:wrap;
            gap:14px;
            padding:20px;
            background:white;
            border:1px solid #dfe5df;
            border-radius:14px;
            margin-bottom:20px;
        }
        .analytics .filters label {
            display:flex;
            flex-direction:column;
            gap:6px;
            font-weight:600;
        }
        .analytics input {
            padding:10px;
            border:1px solid #aab5ad;
            border-radius:7px;
            font:inherit;
        }
        .analytics .btn {
            display:inline-block;
            padding:11px 17px;
            background:#214b39;
            color:white;
            border:1px solid #214b39;
            border-radius:8px;
            text-decoration:none;
            font-weight:600;
            cursor:pointer;
        }
        .analytics .secondary {
            background:white;
            color:#214b39;
        }
        .analytics .muted {
            color:#606b64;
            font-size:14px;
            margin-bottom:16px;
        }
        .analytics .warning {
            background:#fce8e6;
            color:#9b2525;
            padding:16px;
            border-radius:10px;
        }
        @media print {
            .no-print {
                display:none !important;
            }
            .analytics {
                margin:0;
                padding:0;
            }
            .analytics .stat,
            .analytics tr {
                break-inside:avoid;
            }
            .analytics .box {
                overflow:visible;
            }
        }
    
    /* PRINT_A4_OPTIMIZED */
    @media print {

        @page {
            size: A4 portrait;
            margin: 12mm;
        }

        body {
            margin: 0 !important;
            padding: 0 !important;
            background: white !important;
            font-size: 10pt;
        }

        .analytics {
            width: 100% !important;
            max-width: none !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        .analytics h1 {
            font-size: 23pt !important;
            margin: 0 0 8px !important;
        }

        .analytics h2 {
            font-size: 14pt !important;
            margin: 18px 0 10px !important;
            break-after: avoid;
        }

        .analytics .print-page-two {
            break-before: page;
            margin-top: 0 !important;
        }

        .analytics .grid {
            display: grid !important;
            grid-template-columns: repeat(4,minmax(0,1fr)) !important;
            gap: 8px !important;
            margin-bottom: 14px !important;
        }

        .analytics .stat {
            min-width: 0 !important;
            padding: 11px 8px !important;
            box-shadow: none !important;
            break-inside: avoid;
        }

        .analytics .stat span {
            font-size: 9pt !important;
        }

        .analytics .stat strong {
            display: block;
            font-size: 12pt !important;
            margin-top: 6px !important;
        }

        .analytics .tables {
            display: grid !important;
            grid-template-columns: repeat(3,minmax(0,1fr)) !important;
            gap: 8px !important;
            align-items: start;
        }

        .analytics .box {
            min-width: 0 !important;
            box-shadow: none !important;
            overflow: visible !important;
            margin-bottom: 12px !important;
        }

        .analytics .tables .box {
            break-inside: avoid;
        }

        .analytics .box h2 {
            font-size: 11pt !important;
            padding: 10px 7px !important;
            margin: 0 !important;
        }

        .analytics table {
            width: 100% !important;
            min-width: 0 !important;
            border-collapse: collapse;
        }

        .analytics th,
        .analytics td {
            font-size: 10pt !important;
            padding: 8px 6px !important;
            white-space: normal !important;
            overflow-wrap: anywhere;
        }

        .analytics .tables th,
        .analytics .tables td {
            font-size: 9pt !important;
            padding: 7px 4px !important;
        }

        .analytics tr {
            break-inside: avoid;
        }

        .analytics thead {
            display: table-header-group;
        }

        .analytics .muted {
            font-size: 9pt !important;
        }

        .no-print {
            display: none !important;
        }
    }

    .reportbar{display:flex;align-items:center;justify-content:space-between;background:#04352b;padding:16px 6%;color:#ffdc90}
    .reportbar a{color:inherit}
    .reportbar b{font:bold 30px Georgia}
    .reportbar b:before{content:"";display:inline-block;vertical-align:middle;width:46px;height:48px;background:url(/obiimy-original.png) 4.3% 33% / 153.6px 102.4px no-repeat}
    .analytics .ranges{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0}
    .analytics .ranges a{border-radius:28px;padding:8px 16px;text-decoration:none;color:#073b30;border:1px solid #ccb37d}
    .analytics .ranges a:hover,.analytics .ranges a[aria-current]{background:#ffdf92}
    .analytics .bar{display:block;height:7px;border-radius:5px;background:#efeadd;margin-top:5px}
    .analytics .bar i{display:block;height:100%;border-radius:inherit;background:#147458}
    .analytics .trend{display:grid;grid-template-columns:1.2fr 1fr;gap:16px;align-items:start}
    .analytics .trend td:last-child{font-weight:bold;text-align:right}
    @media screen{
      body{margin:0;background:#fffaef;color:#073a2e}
      .analytics{max-width:1240px}
      .analytics h2{font-family:Georgia,serif;color:#063c30}
      .analytics .box,.analytics .filters,.analytics .stat{background:#fffefa;border:1px solid #d8c8a2;border-radius:16px}
      .analytics .grid .stat:first-child{background:linear-gradient(115deg,#052e26,#10644c)}
      .analytics .grid .stat:first-child strong,.analytics .grid .stat:first-child span{color:#ffe09a}
      .analytics .btn:not(.secondary){background:#073b30;color:#ffe09a}
      .analytics th{background:#f4eddc}
      .analytics .box{overflow:auto}
      .analytics .trend table,.analytics .tables table{min-width:0}
      .analytics .trend td,.analytics .tables td{white-space:normal}
    }
    @media(max-width:900px){.analytics .trend,.analytics .tables{grid-template-columns:1fr}}
    @media print{.analytics .trend{display:block}.analytics .bar{display:none}.analytics .trend aside{break-inside:avoid}}
</style>
</head>
<body>
<header class="reportbar no-print"><b>Обійми</b><a href="/pay.php">Каса та чеки →</a></header>
<main class="analytics">

    <div class="analytics-top">
        <div>
            <a class="no-print" href="/">
                &larr; &#1053;а головну
            </a>
        <h1>Аналітика · Обійми</h1>
            <div class="muted">
            Дані за київським часом
            </div>
        </div>

                <?php if (!$error && is_array($data)): ?>
            <a class="btn secondary no-print"
               href="<?= h('/analytics.php?' . http_build_query([
                   'from' => $from,
                   'to' => $to,
                   'export' => 'csv'
               ])) ?>">
                &#1045;&#1082;&#1089;&#1087;&#1086;&#1088;&#1090; &#1091; CSV
            </a>
        <?php endif; ?>

        <button class="btn no-print"
                type="button"
                onclick="window.print()">
            &#1044;рукувати звіт
        </button>
    </div>

    <nav class="ranges no-print" aria-label="Період звіту">
    <?php foreach ([1=>'Сьогодні',7=>'7 днів',30=>'30 днів',0=>'Увесь час'] as $days=>$label):
        $start=$days ? $today->modify('-'.($days-1).' days')->format('Y-m-d') : '';
        $end=$days ? $today->format('Y-m-d') : ''; ?>
        <a href="<?= h('/analytics.php?'.http_build_query(['from'=>$start,'to'=>$end])) ?>" <?= $start===$from && $end===$to?'aria-current="true"':'' ?>><?= $label ?></a>
    <?php endforeach; ?></nav>

    <form method="get" class="filters no-print">
        <label>
            &#1044;ата від
            <input type="date" name="from"
                   value="<?= h($from) ?>">
        </label>

        <label>
            &#1044;ата до
            <input type="date" name="to"
                   value="<?= h($to) ?>">
        </label>

        <button class="btn" type="submit">
            &#1047;астосувати
        </button>

        <a class="btn secondary" href="/analytics.php">
            &#1057;кинути
        </a>
    </form>

    <?php if ($error): ?>

        <p class="warning" role="alert">
            &#1053;екоректний діапазон дат.
        </p>

    <?php else: ?>

    <?php
        $p = $data['payments'];
        $o = $data['orders'];
    ?>

    <p class="muted">
        Оплати та візити за період
        <?= $from ? h($from) : '&#1079; початку' ?>
        &mdash;
        <?= $to ? h($to) : 'без обмежень' ?>
    </p>

    <div class="grid">

        <div class="stat">
            <span>&#1047;агальна сума оплат</span>
            <strong>
                <?= analyticsMoney($p['revenue']) ?> грн
            </strong>
        </div>

        <div class="stat blue">
            <span>&#1050;ількість оплат</span>
            <strong><?= (int)$p['payment_count'] ?></strong>
        </div>

        <div class="stat">
            <span>&#1057;ередній чек</span>
            <strong>
                <?= analyticsMoney($p['average_check']) ?> грн
            </strong>
        </div>

        <div class="stat orange">
            <span>&#1052;аксимальна оплата</span>
            <strong>
                <?= analyticsMoney($p['maximum_payment']) ?> грн
            </strong>
        </div>

    </div>

    <div class="trend">
    <div class="box">
        <h2>&#1042;иручка за днями</h2>
        <table>
            <thead>
                <tr>
                    <th>&#1044;ата</th>
                    <th>&#1050;ількість оплат</th>
                    <th>&#1057;ума, грн</th>
                </tr>
            </thead>
            <tbody>

            <?php foreach ($data['dailyRevenue'] as $row): ?>
                <tr>
                    <td>
                        <?= h(date('d.m.Y',
                            strtotime($row['transaction_date']))) ?>
                    </td>
                    <td><?= (int)$row['payment_count'] ?></td>
                <td><?= analyticsMoney($row['revenue']) ?><span class="bar"><i style="width:<?= round(100*$row['revenue']/$peak,2) ?>%"></i></span></td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$data['dailyRevenue']): ?>
                <tr>
                    <td colspan="3">
                        &#1047;а цей період оплат немає.
                    </td>
                </tr>
            <?php endif; ?>

            </tbody>
        </table>
    </div>

    <aside><div class="box"><h2>Способи оплати</h2>
    <table><thead><tr><th>Спосіб</th><th>Оплат</th><th>Сума, грн</th></tr></thead><tbody>
    <?php foreach ($data['methods'] as $m): ?>
    <tr><td><?= h($channels[$m['channel']]) ?></td><td><?= (int)$m['n'] ?></td>
    <td><?= analyticsMoney($m['revenue']) ?><span class="bar"><i style="width:<?= round(100*$m['revenue']/max(0.01,(float)$p['revenue']),2) ?>%"></i></span></td></tr>
    <?php endforeach; ?>
    <?php if (!$data['methods']): ?><tr><td colspan="3">Оплат немає</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="box"><h2>Бонусна програма</h2><table>
    <tr><td>Нараховано кешбеку</td><td><?= analyticsMoney($earned) ?> ₴</td></tr>
    <tr><td>Списано бонусів</td><td><?= analyticsMoney($spent) ?> ₴</td></tr>
    </table></div></aside></div>
    <h2 class="print-page-two">Бронювання та продажі</h2>
    <p class="muted"><?= h($from ?: 'Початок') ?> — <?= h($to ?: 'без обмежень') ?> · Бронювання за датою візиту, продажі за датою оплати.</p>
    <div class="grid">
    <?php foreach (['Бронювань'=>$booked,'Без скасованих'=>$active,'Скасовано'=>$booked-$active,'Завершено візитів'=>$done] as $label=>$n): ?>
        <div class="stat"><span><?= h($label) ?></span><strong><?= (int)$n ?></strong></div>
    <?php endforeach; ?></div>

    <div class="tables">

        <div class="box">
            <h2>ТОП-5 страв і комплексів</h2>
            <table>
                <thead>
                    <tr>
                        <th>&#1053;азва</th>
                        <th>&#1050;ількість</th>
                    </tr>
                </thead>
                <tbody>
            <?php if (!$data['topFood']): ?><tr><td colspan="2">Немає даних</td></tr><?php endif; ?>
                <?php foreach ($data['topFood'] as $row): ?>
                    <tr>
                        <td><?= h($row['name']) ?></td>
                        <td><?= (int)$row['total'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="box">
            <h2>&#1058;&#1054;&#1055;-5 напоїв</h2>
            <table>
                <thead>
                    <tr>
                        <th>&#1053;азва</th>
                        <th>&#1050;ількість</th>
                    </tr>
                </thead>
                <tbody>
            <?php if (!$data['topDrinks']): ?><tr><td colspan="2">Немає даних</td></tr><?php endif; ?>
                <?php foreach ($data['topDrinks'] as $row): ?>
                    <tr>
                        <td><?= h($row['name']) ?></td>
                        <td><?= (int)$row['total'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="box">
            <h2>Столики без скасувань</h2>
            <table>
                <thead>
                    <tr>
                        <th>&#1057;толик</th>
                        <th>&#1050;ількість</th>
                    </tr>
                </thead>
                <tbody>
            <?php if (!array_sum(array_column($data['tables'],'total'))): ?><tr><td colspan="2">Немає даних</td></tr><?php endif; ?>
                <?php foreach ($data['tables'] as $row): if (!$row['total']) continue; ?>
                    <tr>
                        <td>&#8470; <?= (int)$row['table_number'] ?></td>
                        <td><?= (int)$row['total'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </div>

    <p class="muted">
        Рейтинг за порціями в оплачених виконаних замовленнях зі старого й нового меню. Архівні бронювання без статусу враховано в кількості, але не в завершених візитах.
    </p>

    <h2>Загальна статистика за весь час</h2>
    <div class="grid">

        <div class="stat">
            <span>&#1042;сього замовлень</span>
            <strong><?= (int)$o['total'] ?></strong>
        </div>

        <div class="stat">
            <span>&#1042;иконано</span>
            <strong><?= (int)$o['completed'] ?></strong>
        </div>

        <div class="stat orange">
            <span>&#1043;отується</span>
            <strong><?= (int)$o['preparing'] ?></strong>
        </div>

        <div class="stat blue">
            <span>&#1053;ових замовлень</span>
            <strong><?= (int)$o['new_count'] ?></strong>
        </div>

        <div class="stat red">
            <span>&#1057;касовано</span>
            <strong><?= (int)$o['cancelled'] ?></strong>
        </div>

        <div class="stat">
            <span>&#1050;лієнтів</span>
            <strong><?= (int)$data['clients'] ?></strong>
        </div>

        <div class="stat blue">
            <span>&#1041;ронювань</span>
            <strong><?= (int)$data['reservations'] ?></strong>
        </div>

    </div>
    <?php endif; ?>

</main>
</body>
</html>
