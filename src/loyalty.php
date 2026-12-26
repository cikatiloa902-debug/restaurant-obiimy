<?php
const GUEST_LEVELS = [
    [0,'Bronze',5],
    [300000,'Silver',7],
    [700000,'Gold',10],
    [1500000,'Platinum',15],
];

function guestLevel(int $paid): array {
    $index=0;
    foreach(GUEST_LEVELS as $i=>$tier) {
        if($paid >= $tier[0]) $index=$i;
    }
    [$start,$name,$rate]=GUEST_LEVELS[$index];
    $next=GUEST_LEVELS[$index+1]??null;
    return compact('start','name','rate','next','paid');
}

function guestPaidCents(int $client): int {
    return (int)query('SELECT CAST(COALESCE(SUM(t.amount),0)*100 AS SIGNED)
        FROM `transaction` t JOIN `order` o ON t.order_id=o.order_id
        LEFT JOIN obi_bill b ON b.transaction_id=t.transaction_id
        WHERE COALESCE(b.client_id,o.user_id)=:id',['id'=>$client])->fetchColumn();
}

function guestReward(int $due, array $level): int {
    return intdiv($due*$level['rate']+50,100);
}

function guestProgress(array $level): void {
    $next=$level['next'];
    if(!$next){echo '<p>Найвищий рівень програми</p>';return;}
    $left=$next[0]-$level['paid'];
    ?>
    <div class="tier-progress">
    <progress aria-label="До рівня <?= $next[1] ?>" max="<?= $next[0]-$level['start'] ?>" value="<?= $level['paid']-$level['start'] ?>"></progress>
    До <?= $next[1] ?> · ще <?= number_format($left/100,2,',',' ') ?> ₴ оплат
    </div>
    <?php
}
