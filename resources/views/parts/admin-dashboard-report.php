<?php
$trendRows=$report['trend'];
$trendMaximum=max(array_merge([1.0],array_map(static fn(array $day):float=>(float)$day['total'],$trendRows)));
$trendPoints=[];
foreach ($trendRows as $index=>$day) {
    $x=count($trendRows)>1?30+($index/(count($trendRows)-1))*640:350;
    $y=216-((float)$day['total']/$trendMaximum)*162;
    $trendPoints[]=round($x,1).','.round($y,1);
}
$statusTotal=array_sum($report['statuses']);
$collected=(float)$report['financials']['collected'];
$refunded=(float)$report['refundTotal'];
$net=max(0,$collected-$refunded);
?>
<div class="admin-dashboard-heading">
  <div><p>Store overview</p><h1>Dashboard</h1><span>Sales, orders, and catalog activity from your store.</span></div>
  <form method="get" class="report-filter"><label>From<input type="date" name="from" value="<?= e($report['from']) ?>" required></label><label>To<input type="date" name="to" value="<?= e($report['to']) ?>" required></label><button>Apply dates</button></form>
</div>
<div class="stats" aria-label="Store totals"><?php foreach ($counts as $name=>$count): ?><div><strong><?= (int)$count ?></strong><span><?= e(str_replace('_',' ',$name)) ?></span></div><?php endforeach; ?></div>
<div class="admin-overview-grid">
  <section class="admin-card admin-sales-card" aria-labelledby="admin-sales-title">
    <div class="admin-card-head"><div><p>Sales growth</p><h2 id="admin-sales-title">R<?= e(number_format($collected,2)) ?></h2><span>Collected order total before refunds</span></div><span class="admin-period"><?= e($report['from']) ?> to <?= e($report['to']) ?></span></div>
    <div class="admin-chart" role="img" aria-label="Collected sales for <?= count($trendRows) ?> days in the selected period"><svg viewBox="0 0 700 240" preserveAspectRatio="none" aria-hidden="true"><path class="admin-chart-grid" d="M30 54H670M30 108H670M30 162H670M30 216H670"/><?php if ($trendPoints): ?><polyline class="admin-chart-fill" points="30,216 <?= e(implode(' ',$trendPoints)) ?> 670,216"/><polyline class="admin-chart-line" points="<?= e(implode(' ',$trendPoints)) ?>"/><?php foreach ($trendPoints as $point): [$cx,$cy]=explode(',',$point); ?><circle class="admin-chart-point" cx="<?= e($cx) ?>" cy="<?= e($cy) ?>" r="4"/><?php endforeach; ?><?php endif; ?></svg><?php if (!$trendRows): ?><p class="admin-chart-empty">No paid orders in this period.</p><?php endif; ?></div>
    <div class="admin-chart-foot"><span><?= e($report['from']) ?></span><span><?= e($report['to']) ?></span></div>
  </section>
  <section class="admin-card admin-status-card" aria-labelledby="admin-status-title">
    <div class="admin-card-head"><div><p>Order activity</p><h2 id="admin-status-title"><?= (int)$statusTotal ?> orders</h2><span>All statuses in the selected period</span></div><a href="/admin/orders/">View all</a></div>
    <?php if ($statusTotal): ?><div class="admin-status-bars"><?php foreach ($report['statuses'] as $status=>$count): $percentage=round($count/$statusTotal*100,1); ?><div class="admin-status-row"><div><span><?= e(ucwords(str_replace('_',' ',$status))) ?></span><strong><?= (int)$count ?></strong></div><span class="admin-progress"><i style="--progress:<?= e($percentage) ?>%"></i></span></div><?php endforeach; ?></div><?php else: ?><p class="admin-empty">No orders in this period.</p><?php endif; ?>
    <div class="admin-status-foot"><span>Pending orders</span><strong><?= (int)($report['statuses']['pending_payment']??0) ?></strong></div>
  </section>
  <section class="admin-card admin-finance-card" aria-labelledby="admin-finance-title">
    <div class="admin-card-head"><div><p>Finance summary</p><h2 id="admin-finance-title">R<?= e(number_format($net,2)) ?></h2><span>Collected less processed refunds</span></div></div>
    <div class="admin-finance-bars"><div><span>Collected</span><strong>R<?= e(number_format($collected,2)) ?></strong><i style="--bar:<?= $collected>0?'100':'0' ?>%"></i></div><div><span>Refunded</span><strong>R<?= e(number_format($refunded,2)) ?></strong><i style="--bar:<?= $collected>0?e(min(100,round($refunded/$collected*100,1))):'0' ?>%"></i></div><div><span>Paid orders</span><strong><?= (int)$report['financials']['paid_orders'] ?></strong><i style="--bar:<?= $statusTotal>0?e(min(100,round((int)$report['financials']['paid_orders']/$statusTotal*100,1))):'0' ?>%"></i></div></div>
  </section>
  <section class="admin-card admin-products-card" aria-labelledby="admin-products-title">
    <div class="admin-card-head"><div><p>Catalog</p><h2 id="admin-products-title">Product overview</h2></div><a href="/admin/products/">View all</a></div>
    <div class="admin-table-scroll"><table><thead><tr><th>Product</th><th>ID</th><th>Price</th><th>Quantity</th><th>Status</th></tr></thead><tbody><?php foreach ($dashboardProducts as $item): ?><tr><td><a class="admin-product-name" href="/admin/products/<?= (int)$item['id'] ?>/"><img src="<?= e($item['image_path']?:'/assets/empty.png') ?>" alt="" loading="lazy"><span><?= e($item['name']) ?></span></a></td><td>#<?= (int)$item['id'] ?></td><td><?= $item['effective_price']!==null?'R'.e(number_format((float)$item['effective_price'],2)):'Pending' ?></td><td><?= $item['stock_quantity']!==null?(int)$item['stock_quantity']:'—' ?></td><td><span class="admin-stock <?= $item['stock_status']==='instock'?'is-instock':'is-outofstock' ?>"><?= $item['stock_status']==='instock'?'In stock':'Out of stock' ?></span></td></tr><?php endforeach; ?></tbody></table></div>
  </section>
</div>
<details class="admin-detail-reports"><summary>Detailed reports</summary><div class="admin-detail-reports-body">
  <h2>Sales from <?= e($report['from']) ?> to <?= e($report['to']) ?></h2><div class="report-grid"><div><strong>R<?= e($report['financials']['merchandise']) ?></strong><span>Merchandise before discounts</span></div><div><strong>R<?= e($report['financials']['discounts']) ?></strong><span>Discounts</span></div><div><strong>R<?= e($report['financials']['shipping']) ?></strong><span>Shipping charged</span></div><div><strong>R<?= e($report['financials']['tax']) ?></strong><span>Tax charged</span></div><div><strong><?= (int)$report['failedPayments'] ?></strong><span>Failed payments</span></div><div><strong><?= (int)($report['statuses']['completed']??0) ?></strong><span>Completed orders</span></div><div><strong><?= (int)($report['inventory']['low_stock']??0) ?></strong><span>Low stock</span></div><div><strong><?= (int)($report['inventory']['out_of_stock']??0) ?></strong><span>Out of stock</span></div></div>
  <h2>Sales by day</h2><div class="admin-table-scroll"><table><thead><tr><th>Day</th><th>Paid orders</th><th>Collected total</th></tr></thead><tbody><?php foreach ($trendRows as $day): ?><tr><td><?= e($day['day']) ?></td><td><?= (int)$day['orders'] ?></td><td>R<?= e($day['total']) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <h2>Best-selling products</h2><div class="admin-table-scroll"><table><thead><tr><th>Product</th><th>Units</th><th>Merchandise total</th></tr></thead><tbody><?php foreach ($report['best'] as $item): ?><tr><td><a href="/admin/products/<?= (int)$item['product_id'] ?>/"><?= e($item['name']) ?></a></td><td><?= (int)$item['units'] ?></td><td>R<?= e($item['merchandise_total']) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <h2>Recent orders</h2><div class="admin-table-scroll"><table><thead><tr><th>Order</th><th>Status</th><th>Total</th><th>Created</th></tr></thead><tbody><?php foreach ($report['recent'] as $order): ?><tr><td><a href="/admin/orders/"><?= e($order['order_number']) ?></a></td><td><?= e($order['status']) ?></td><td>R<?= e($order['grand_total']) ?></td><td><?= e($order['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div>
</div></details>
