<?php
// One-big-page print log: kind filter + shared print-entries fragment.
// @see TOGoS_TS1010_PageAction_ShowPrintsPage
$PU->emitHtmlBoilerplate("Print Log", $viewVars);
?>
<p class="filters">
	<?php
	// kind => print-entries badge, for the (count) suffixes; only populated
	// when showing the unfiltered set (see ShowPrintsPage).
	$kindBadges = ['print' => 'Print', 'log' => 'Log', 'anchor' => 'Anchor'];
	$labels = ['' => 'all', 'print' => 'print events', 'log' => 'log entries', 'anchor' => 'anchors'];
	foreach( $labels as $key => $label ) {
		$count = $key !== '' && isset($counts[$kindBadges[$key]]) ? ' '.$counts[$kindBadges[$key]] : '';
		if( $kind === $key ) $segs[] = '<b>'.$PU->e($label.$count).'</b>';
		else $segs[] = '<a href="'.$PU->e($key === '' ? $PU->url('/prints') : $PU->url('/prints', ['kind' => $key])).'">'
			.$PU->e($label.$count).'</a>';
	}
	echo implode(' · ', $segs);
	?>
</p>
<?php if( empty($entries) ): ?>
	<p class="muted">No print log entries found — is 3DPrintingLog.org imported?</p>
<?php else: ?>
	<?php $PU->emitView('print-entries', ['entries' => $entries]); ?>
<?php endif; ?>
<?php $PU->emitHtmlFooter(); ?>
