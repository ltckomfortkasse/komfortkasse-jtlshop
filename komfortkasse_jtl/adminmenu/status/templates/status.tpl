<div id="status">
	<h3>Verbindung zu Komfortkasse</h3>

	{if isset($kk_connect_error) && $kk_connect_error}
		<div class="alert alert-danger">Die Sitzung ist abgelaufen. Bitte laden Sie diese Seite neu und klicken Sie erneut auf den Button.</div>
	{/if}

	<p id="komfortkasse_connect_status">Status: <strong>{if $kk_connected}Verbunden{else}Nicht verbunden{/if}</strong></p>

	<form method="post" target="_blank" rel="noopener">
		<input type="hidden" name="jtl_token" value="{$smarty.session.jtl_token}">
		<input type="hidden" name="kk_connect" value="1">
		<button type="submit" id="komfortkasse_connect_button" class="btn btn-primary">{if $kk_connected}Neu verbinden{else}Mit Komfortkasse verbinden{/if}</button>
	</form>

	<p class="mt-3">Sie melden sich bei Komfortkasse an und best&auml;tigen die Verbindung. Danach tr&auml;gt Komfortkasse die Verbindungsdaten unten ein.</p>
	{if $kk_connected}
		<p>Neu verbinden ersetzt die bestehende Verbindung dieses Shops, auch wenn sie zu einem anderen Komfortkasse-Shop oder -Konto geh&ouml;rt.</p>
	{/if}

	<h3 class="mt-4">Verbindungsdaten</h3>
	<p>Diese Felder setzt Komfortkasse beim Verbinden. Sie werden hier nur angezeigt und lassen sich nicht &auml;ndern.</p>
	<div id="komfortkasse_connection">
		{foreach $kk_connection as $kkField}
			<div class="form-group">
				<label for="{$kkField.id}">{$kkField.label}</label>
				{if $kkField.multiline && $kkField.value !== ''}
					<textarea id="{$kkField.id}" class="form-control" rows="4" readonly>{$kkField.value|escape:'html'}</textarea>
				{else}
					<input id="{$kkField.id}" class="form-control" type="text" value="{$kkField.value|escape:'html'}" readonly>
				{/if}
			</div>
		{/foreach}
	</div>
</div>
