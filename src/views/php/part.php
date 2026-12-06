<?php
// "Nice" part page: title, then composed of shared fragments (params flow
// through from the PageAction; see emitView/viewBlob). Membership and
// see-also lines live in nice-head so group pages get them too.
// @see TOGoS_TS1010_PageAction_ShowPartPage
?>
<?php
$pid = $PU->shortUri($uri);
$PU->emitHtmlBoilerplate(trim($pid.(($heading && $heading !== $pid) ? ' · '.$heading : '')), $viewVars);
$vars = get_defined_vars(); // page params for the fragments (they do not inherit scope)
$PU->emitView('nice-head', $vars);
if( !empty($printEntries) ):
	?><h2 class="section-h">Print log</h2><?php
	$PU->emitView('print-entries', ['entries' => $printEntries]);
endif;
$PU->emitView('statements-table', $vars);
$PU->emitHtmlFooter();
