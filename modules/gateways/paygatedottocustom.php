<?php
if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

if (!function_exists('paygatedotto_http_get')) {
    /**
     * Perform an HTTP GET request using cURL.
     * Drop-in replacement for file_get_contents() on a URL:
     * returns the response body as a string, or false on failure.
     */
    function paygatedotto_http_get($url)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $response = curl_exec($ch);
        if ($response === false || curl_errno($ch)) {
            curl_close($ch);
            return false;
        }
        curl_close($ch);
        return $response;
    }
}

if (!function_exists('paygatedotto_clean_host')) {
    /** A domain setting reduced to a lowercase host ('' when empty or not a valid host name). */
    function paygatedotto_clean_host($value)
    {
        $host = strtolower(trim((string) $value));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = rtrim((string) strtok($host . '/', '/'), '.');
        return preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host) ? $host : '';
    }
}

if (!function_exists('paygatedotto_is_paygate_host')) {
    /** Whether a host belongs to PayGate itself (paygate.to / paygate.sbs and their subdomains). */
    function paygatedotto_is_paygate_host($host)
    {
        return $host === 'paygate.to' || $host === 'paygate.sbs' || (bool) preg_match('/\.paygate\.(to|sbs)$/', $host);
    }
}

if (!function_exists('paygatedotto_checkout_host')) {
    /**
     * Your own checkout domain (Custom Domain). PayGate addresses such as checkout.paygate.to
     * no longer accept store traffic and are never used: '' means not set up.
     */
    function paygatedotto_checkout_host($params)
    {
        $host = paygatedotto_clean_host(isset($params['custom_domain']) ? $params['custom_domain'] : '');
        return paygatedotto_is_paygate_host($host) ? '' : $host;
    }
}

if (!function_exists('paygatedotto_api_host')) {
    /**
     * Host for server-to-server API calls: the "API Domain" setting (your dedicated PayGate
     * API endpoint api-….paygate.to, or your own API domain), otherwise your own Custom Domain.
     * The shared api.paygate.to no longer accepts store traffic and is never used: '' means not set up.
     */
    function paygatedotto_api_host($params)
    {
        $host = paygatedotto_clean_host(isset($params['api_domain']) ? $params['api_domain'] : '');
        if (preg_match('/^api-(?:[a-z0-9]{1,34}-)?[0-9a-f]{24}\.paygate\.to$/', $host)) {
            return $host;
        }
        if ($host === '' || paygatedotto_is_paygate_host($host)) {
            return paygatedotto_checkout_host($params);
        }
        return $host;
    }
}

/**
 * A provider id as PayGate lists it (lower case letters, digits, "_" and "-").
 */
function paygatedottocustom_provider_id($id)
{
    return strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $id));
}

/**
 * PayGate's live provider list (control/provider-status/), read server side through the
 * API host (API Domain, else your own Custom Domain). Not cached, so the settings page
 * always shows the current list, status and minimums.
 *
 * @return array|false map of provider id => array('name', 'status', 'minimum_amount', 'minimum_currency').
 */
function paygatedottocustom_fetch_providers($params)
{
    $hosts = array_filter(array(paygatedotto_api_host($params)));
    foreach ($hosts as $host) {
        if (!preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
            continue;
        }
        $data = json_decode((string) paygatedotto_http_get('https://' . $host . '/control/provider-status/'), true);
        if (!is_array($data) || empty($data['providers']) || !is_array($data['providers'])) {
            continue;
        }
        $providers = array();
        foreach ($data['providers'] as $provider) {
            if (!is_array($provider) || empty($provider['id'])) {
                continue;
            }
            $id = paygatedottocustom_provider_id($provider['id']);
            if ($id === '') {
                continue;
            }
            $name = isset($provider['provider_name']) ? trim(strip_tags((string) $provider['provider_name'])) : '';
            $providers[$id] = array(
                'name' => $name !== '' ? $name : $id,
                'status' => isset($provider['status']) ? strtolower(preg_replace('/[^A-Za-z]/', '', (string) $provider['status'])) : '',
                'minimum_amount' => (isset($provider['minimum_amount']) && is_numeric($provider['minimum_amount'])) ? 0 + $provider['minimum_amount'] : '',
                'minimum_currency' => isset($provider['minimum_currency']) ? strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $provider['minimum_currency'])) : '',
            );
        }
        if (!empty($providers)) {
            return $providers;
        }
    }
    return false;
}

/**
 * The providers the admin ticked ("provider_<id>" settings), in settings order.
 *
 * Versions before this one stored a single tag in "custom_provider"; that tag is used
 * until a provider is ticked and saved.
 */
function paygatedottocustom_selected_providers($settings)
{
    $ids = array();
    foreach ((array) $settings as $key => $value) {
        if (strpos((string) $key, 'provider_') === 0 && $value === 'on') {
            $id = paygatedottocustom_provider_id(substr($key, 9));
            if ($id !== '' && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
    }
    if (empty($ids) && !empty($settings['custom_provider'])) {
        $legacy = paygatedottocustom_provider_id($settings['custom_provider']);
        if ($legacy !== '') {
            $ids[] = $legacy;
        }
    }
    return $ids;
}

/**
 * This gateway's saved settings, for config(), which WHMCS calls without parameters.
 * WHMCS 9 stores them encrypted, so they are read through WHMCS when it can.
 */
function paygatedottocustom_saved_settings()
{
    if (class_exists('\WHMCS\Module\GatewaySetting')) {
        try {
            return array_map('strval', (array) \WHMCS\Module\GatewaySetting::getForGateway('paygatedottocustom'));
        } catch (\Exception $e) {
            // Fall back to reading the table directly.
        }
    }
    try {
        $rows = \WHMCS\Database\Capsule::table('tblpaymentgateways')->where('gateway', 'paygatedottocustom')->orderBy('id')->get(array('setting', 'value'));
    } catch (\Exception $e) {
        return array();
    }
    $settings = array();
    foreach ($rows as $row) {
        $settings[$row->setting] = (string) $row->value;
    }
    return $settings;
}

/**
 * The last provider list read from PayGate (names and minimums), kept in mod_paygatedotto
 * for when the live list cannot be loaded.
 */
function paygatedottocustom_stored_providers()
{
    try {
        $value = \WHMCS\Database\Capsule::table('mod_paygatedotto')->where('name', 'custom_providers')->value('value');
    } catch (\Exception $e) {
        return array();
    }
    $providers = json_decode((string) $value, true);
    return is_array($providers) ? $providers : array();
}

function paygatedottocustom_store_providers($providers, $selected = array())
{
    // Ticked providers the live list no longer has keep their name, marked as no longer listed.
    $previous = paygatedottocustom_stored_providers();
    foreach ((array) $selected as $id) {
        if (!isset($providers[$id]) && !empty($previous[$id]['name'])) {
            $providers[$id] = array('name' => $previous[$id]['name'], 'status' => 'unlisted', 'minimum_amount' => '', 'minimum_currency' => '');
        }
    }
    try {
        paygatedotto_cb_secret(); // creates the mod_paygatedotto table on first use
        $json = json_encode($providers);
        if (\WHMCS\Database\Capsule::table('mod_paygatedotto')->where('name', 'custom_providers')->exists()) {
            \WHMCS\Database\Capsule::table('mod_paygatedotto')->where('name', 'custom_providers')->update(array('value' => $json));
        } else {
            \WHMCS\Database\Capsule::table('mod_paygatedotto')->insert(array('name' => 'custom_providers', 'value' => $json));
        }
    } catch (\Exception $e) {
        // Not critical: the live list is read again next time.
    }
}

/**
 * Settings fields: one tick box per provider from the live list, with its status and
 * minimum. The list is loaded live only on admin pages; elsewhere the saved selection
 * is described without calling PayGate.
 */
function paygatedottocustom_provider_fields()
{
    static $fields = null;
    if ($fields !== null) {
        return $fields;
    }
    require_once __DIR__ . '/paygatedotto/lib.php';

    $saved = paygatedottocustom_saved_settings();
    $selected = paygatedottocustom_selected_providers($saved);
    $ticked = false;
    foreach ($saved as $key => $value) {
        if (strpos($key, 'provider_') === 0 && $value === 'on') {
            $ticked = true;
        }
    }
    $stored = paygatedottocustom_stored_providers();
    $live = defined('ADMINAREA') ? paygatedottocustom_fetch_providers($saved) : false;
    if ($live !== false) {
        paygatedottocustom_store_providers($live, $selected);
    }

    // Saved providers PayGate no longer lists stay visible so they can be unticked.
    $rows = $live !== false ? $live : array();
    foreach ($selected as $id) {
        if (!isset($rows[$id])) {
            $rows[$id] = array(
                'name' => !empty($stored[$id]['name']) ? $stored[$id]['name'] : $id,
                'status' => $live !== false ? 'unlisted' : 'unknown',
                'minimum_amount' => '',
                'minimum_currency' => '',
            );
        }
    }

    $badges = array(
        'active' => array('Active', '#008a20'),
        'unstable' => array('Unstable', '#b26200'),
        'disabled' => array('Disabled', '#d63638'),
        'unlisted' => array('No longer listed', '#d63638'),
        'unknown' => array('Status not loaded', '#646970'),
    );
    $fields = array();
    $unavailable = array();
    $warn = false;
    foreach ($rows as $id => $row) {
        $checked = in_array($id, $selected, true);
        // A disabled provider cannot be newly ticked; one that is already ticked can still be unticked.
        if ($row['status'] === 'disabled' && !$checked) {
            $unavailable[] = htmlspecialchars($row['name'], ENT_QUOTES);
            continue;
        }
        if ($checked && $live !== false && $row['status'] !== 'active') {
            $warn = true;
        }
        $badge = isset($badges[$row['status']]) ? $badges[$row['status']] : array(htmlspecialchars(ucfirst($row['status']), ENT_QUOTES), '#b26200');
        $minimum = $row['minimum_amount'] !== '' ? 'minimum ' . htmlspecialchars($row['minimum_amount'] . ' ' . $row['minimum_currency'], ENT_QUOTES) : 'no listed minimum';
        $fields['provider_' . $id] = array(
            'FriendlyName' => htmlspecialchars($row['name'], ENT_QUOTES),
            'Type' => 'yesno',
            'Description' => '<span style="color:' . $badge[1] . ';font-weight:600;">' . $badge[0] . '</span> &middot; ' . $minimum . ' &middot; <code>' . htmlspecialchars($id, ENT_QUOTES) . '</code>',
        );
        // Until a selection is saved, the provider of the old single-tag setting is pre-ticked.
        if ($checked && !$ticked) {
            $fields['provider_' . $id]['Default'] = 'on';
        }
    }

    $intro = 'Tick one or more providers below. With one provider clients go straight to it; with more, they choose one on the invoice. The list, status and minimums are loaded live from PayGate.to each time this page opens.';
    if (defined('ADMINAREA') && $live === false) {
        $intro .= '<br><span style="color:#d63638;">Could not load the provider list from PayGate.to right now. Reload this page in a moment. Your saved providers are kept when you save other settings.</span>';
    }
    if ($warn) {
        $intro .= '<br><span style="color:#b26200;">Some ticked providers are not active right now. Clients may not be able to pay with them until they are active again, so consider unticking them.</span>';
    }
    if (!empty($unavailable)) {
        $intro .= '<br>Disabled right now (cannot be ticked): ' . implode(', ', $unavailable) . '.';
    }
    // A field without a type is shown as text only, with no input.
    $fields = array(
        'providers_note' => array(
            'FriendlyName' => 'Payment Providers',
            'Description' => $intro,
        ),
    ) + $fields;
    return $fields;
}

function paygatedottocustom_MetaData()
{
    return array(
        'DisplayName' => 'PayGate.to Card Custom',
        'DisableLocalCreditCardInput' => true,
    );
}

function paygatedottocustom_config()
{
    return array(
        'FriendlyName' => array(
            'Type' => 'System',
            'Value' => 'PayGate.to Card Custom',
        ),
        'description' => array(
            'FriendlyName' => 'Description',
            'Type' => 'textarea',
            'Rows' => '3',
            'Cols' => '25',
            'Default' => 'Pay securely with your debit or credit card.',
            'Description' => 'Shown to the client on the invoice, above the Pay Now button.',
        ),
        'custom_domain' => array(
            'FriendlyName' => 'Custom Domain',
            'Type' => 'text',
			'Default' => '',
            'Description' => 'Required. Your own checkout domain, for example checkout.yourdomain.com, connected with the <a href="https://paygate.to/white-label-api-custom-domain-guide/" target="_blank" rel="noopener">custom domain guide</a>. PayGate addresses such as checkout.paygate.to are no longer accepted.',
        ),
        'api_domain' => array(
            'FriendlyName' => 'API Domain',
            'Type' => 'text',
            'Default' => '',
            'Description' => 'Your free dedicated API endpoint from <a href="https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint" target="_blank" rel="noopener">paygate.to</a>, e.g. api-yourshop-1a2b&hellip;.paygate.to, or your own API domain, used for wallet, conversion and provider list calls. Leave empty only if your Custom Domain above also serves the API. The shared api.paygate.to is no longer accepted.',
        ),
        'wallet_address' => array(
            'FriendlyName' => 'USDC Polygon Wallet Address',
            'Type' => 'text',
            'Description' => 'Insert your USDC (Polygon) wallet address to receive instant payouts. Payouts may be sent in ETH or USDC or USDT (Polygon or BEP-20) or POL native token. Same wallet should work to receive all. Make sure you use a self-custodial wallet to receive payouts.',
        ),
    ) + paygatedottocustom_provider_fields() + array(
        'tolerance_percentage' => array(
            'FriendlyName' => 'Fees Tolerance',
            'Type' => 'dropdown',
            'Options' => array(
                '0.90' => '10%',
                '0.80' => '20%',
                '0.70' => '30%',
                '0.60' => '40%',
                '0.50' => '50%',
                '0.40' => '60%',
                '0.30' => '70%',
                '0.20' => '80%',
                '0.10' => '90%',
                '0' => 'Disabled amount detection',
            ),
            'Default' => '0.60',
            'Description' => 'Select percentage to tolerate higher provider fees while detecting manipulation by bad customers at checkout page.',
        ),
		'minimum_amount' => array(
            'FriendlyName' => 'Minimum Invoice Amount (USD)',
            'Type' => 'text',
            'Size' => '5',
            'Default' => '15',
            'Description' => 'Set the minimum invoice total (in USD) allowed for this payment method. Each provider\'s own minimum is checked too.',
        ),
    );
}

/**
 * Called by WHMCS when the settings are saved: at least one provider must stay ticked.
 */
if (!function_exists('paygatedotto_validate_domains')) {
    /**
     * Settings check: your own checkout domain and an API endpoint (dedicated api-….paygate.to or your
     * own API domain) are required; the shared PayGate addresses no longer accept store payments.
     */
    function paygatedotto_validate_domains($params)
    {
        if (paygatedotto_checkout_host($params) === '') {
            throw new \WHMCS\Exception\Module\InvalidConfiguration('Custom Domain is required: enter your own checkout domain, for example checkout.yourdomain.com. PayGate addresses such as checkout.paygate.to are no longer accepted.');
        }
        $apiSetting = isset($params['api_domain']) ? trim((string) $params['api_domain']) : '';
        $apiHost = paygatedotto_clean_host($apiSetting);
        if ($apiSetting !== '' && ($apiHost === '' || (paygatedotto_is_paygate_host($apiHost) && !preg_match('/^api-(?:[a-z0-9]{1,34}-)?[0-9a-f]{24}\.paygate\.to$/', $apiHost)))) {
            throw new \WHMCS\Exception\Module\InvalidConfiguration('API Domain: enter your free dedicated API endpoint (api-yourshop-….paygate.to) or your own API domain, or leave it empty if your Custom Domain also serves the API. The shared api.paygate.to is no longer accepted.');
        }
        if (paygatedotto_api_host($params) === '') {
            throw new \WHMCS\Exception\Module\InvalidConfiguration('API Domain is required: enter your free dedicated API endpoint (api-yourshop-….paygate.to) or your own API domain. The shared api.paygate.to is no longer accepted.');
        }
    }
}

function paygatedottocustom_config_validate($params)
{
    paygatedotto_validate_domains($params);
    $ticked = array();
    foreach ($params as $key => $value) {
        if (strpos((string) $key, 'provider_') === 0 && $value === 'on') {
            $ticked[] = $key;
        }
    }
    // No tick boxes are shown when the list could not be loaded and nothing was saved yet: nothing to check.
    $listed = false;
    foreach (array_keys(paygatedottocustom_provider_fields()) as $key) {
        if (strpos($key, 'provider_') === 0) {
            $listed = true;
        }
    }
    if ($listed && empty($ticked)) {
        throw new \WHMCS\Exception\Module\InvalidConfiguration('Please tick at least one payment provider.');
    }
}

function paygatedottocustom_link($params)
{
    $walletAddress = $params['wallet_address'];
    $customDomain = paygatedotto_checkout_host($params);
	$selectedProviders = paygatedottocustom_selected_providers($params);
    $amount = $params['amount'];
    $invoiceId = $params['invoiceid'];
	$email = $params['clientdetails']['email'];
    $systemUrl = rtrim($params['systemurl'], '/');
    $redirectUrl = $systemUrl . '/modules/gateways/callback/paygatedottocustom.php';
	$invoiceLink = $systemUrl . '/viewinvoice.php?id=' . $invoiceId;
	$paygatedotto_paygatedottocustom_currency = $params['currency'];
	// Callback signed with a secret kept only in this WHMCS database (see paygatedotto/lib.php).
	require_once __DIR__ . '/paygatedotto/lib.php';
	$sig = paygatedotto_cb_sig($invoiceId);
	$callback_URL = $redirectUrl . '?invoice_id=' . $invoiceId . '&sig=' . $sig;

    $minimumAmount = isset($params['minimum_amount']) && is_numeric($params['minimum_amount']) ? floatval($params['minimum_amount']) : 15.0;

    if (empty($selectedProviders)) {
        return "Error: No payment provider is set up for this payment method yet, please choose another payment method.";
    }
    if (paygatedotto_api_host($params) === '' || paygatedotto_checkout_host($params) === '') {
        return "Error: This payment method is not set up yet. Please choose another payment method or contact us.";
    }

if ($paygatedotto_paygatedottocustom_currency === 'USD') {
        $paygatedotto_paygatedottocustom_final_total = $amount;
		} else {
		
$paygatedotto_paygatedottocustom_response = paygatedotto_http_get('https://' . paygatedotto_api_host($params) . '/control/convert.php?value=' . $amount . '&from=' . strtolower($paygatedotto_paygatedottocustom_currency));


$paygatedotto_paygatedottocustom_conversion_resp = json_decode($paygatedotto_paygatedottocustom_response, true);

if ($paygatedotto_paygatedottocustom_conversion_resp && isset($paygatedotto_paygatedottocustom_conversion_resp['value_coin'])) {
    // Escape output
    $paygatedotto_paygatedottocustom_final_total	= $paygatedotto_paygatedottocustom_conversion_resp['value_coin'];      
} else {
	return "Error: Payment could not be processed, please try again (unsupported store currency)";
}	
		}
		
if ($paygatedotto_paygatedottocustom_final_total < $minimumAmount) {
return "Error: Invoice total must be $" . number_format($minimumAmount, 2) . " USD or more for the selected payment provider.";
}

    // The ticked providers that can take this invoice: PayGate's live list (or the last one
    // read, if it cannot be loaded now) gives each provider's status and own minimum. The
    // minimum is compared in USD, or in the invoice currency when the provider lists it in
    // that currency; otherwise the provider checks it.
    $liveProviders = paygatedottocustom_fetch_providers($params);
    if ($liveProviders !== false) {
        paygatedottocustom_store_providers($liveProviders, $selectedProviders);
        $providerInfo = $liveProviders;
    } else {
        $providerInfo = paygatedottocustom_stored_providers();
    }
    $offeredProviders = array();
    $belowMinimum = array();
    foreach ($selectedProviders as $providerId) {
        $info = isset($providerInfo[$providerId]) ? $providerInfo[$providerId] : array();
        if ($liveProviders !== false && isset($info['status']) && $info['status'] === 'disabled') {
            continue;
        }
        $providerName = !empty($info['name']) ? $info['name'] : ucfirst($providerId);
        if (!empty($info['minimum_amount']) && is_numeric($info['minimum_amount'])) {
            $providerMinimum = (float) $info['minimum_amount'];
            $providerMinimumCurrency = isset($info['minimum_currency']) ? strtoupper((string) $info['minimum_currency']) : '';
            $compare = null;
            if ($providerMinimumCurrency === 'USD') {
                $compare = (float) $paygatedotto_paygatedottocustom_final_total;
            } elseif ($providerMinimumCurrency === strtoupper($paygatedotto_paygatedottocustom_currency)) {
                $compare = (float) $amount;
            }
            if ($compare !== null && $compare < $providerMinimum) {
                $belowMinimum[] = array($providerMinimum, $providerMinimumCurrency);
                continue;
            }
        }
        $offeredProviders[] = array('id' => $providerId, 'name' => $providerName);
    }
    if (empty($offeredProviders)) {
        if (count($selectedProviders) === 1 && count($belowMinimum) === 1) {
            return "Error: Invoice total must be " . $belowMinimum[0][0] . " " . $belowMinimum[0][1] . " or more for the selected payment provider.";
        }
        return "Error: The payment providers of this payment method cannot take this invoice right now (below their minimum or unavailable), please choose another payment method.";
    }

		
$paygatedotto_paygatedottocustom_gen_wallet = paygatedotto_http_get('https://' . paygatedotto_api_host($params) . '/control/wallet.php?address=' . $walletAddress .'&callback=' . urlencode($callback_URL));


	$paygatedotto_paygatedottocustom_wallet_decbody = json_decode($paygatedotto_paygatedottocustom_gen_wallet, true);

 // Check if decoding was successful
    if ($paygatedotto_paygatedottocustom_wallet_decbody && isset($paygatedotto_paygatedottocustom_wallet_decbody['address_in'])) {
        // Store the address_in as a variable
        $paygatedotto_paygatedottocustom_gen_addressIn = $paygatedotto_paygatedottocustom_wallet_decbody['address_in'];
        $paygatedotto_paygatedottocustom_gen_polygon_addressIn = $paygatedotto_paygatedottocustom_wallet_decbody['polygon_address_in'];
		$paygatedotto_paygatedottocustom_gen_callback = $paygatedotto_paygatedottocustom_wallet_decbody['callback_url'];
		
		
		 // Update the invoice description to include address_in
            $invoiceDescription = "Payment reference number: $paygatedotto_paygatedottocustom_gen_polygon_addressIn";

            // Update the invoice notes, without overwriting notes the admin wrote
            $invoice = localAPI("GetInvoice", array('invoiceid' => $invoiceId), null);
            $currentNotes = isset($invoice['notes']) ? trim((string) $invoice['notes']) : '';
            if ($currentNotes !== $invoiceDescription && ($currentNotes === '' || strpos($currentNotes, 'Payment reference number: ') === 0)) {
                localAPI("UpdateInvoice", array('invoiceid' => $invoiceId, 'notes' => $invoiceDescription));
            }

		
		
    } else {
return "Error: Payment could not be processed, please try again (wallet address error)";
    }
	
	
    $paymentUrls = array();
    foreach ($offeredProviders as $offered) {
        $paymentUrls[] = 'https://' . $customDomain . '/process-payment.php?address=' . $paygatedotto_paygatedottocustom_gen_addressIn . '&amount=' . $amount . '&provider=' . rawurlencode($offered['id']) . '&email=' . urlencode($email) . '&currency=' . $paygatedotto_paygatedottocustom_currency;
    }

    // One provider: the pay button is a form, so the WHMCS forwarding page sends the client
    // straight to it. Several: links only (no form), because that page auto-submits the first
    // form it finds; the client chooses on the invoice.
    if (count($offeredProviders) === 1) {
        return paygatedotto_description_html('paygatedottocustom') . paygatedotto_pay_button($paymentUrls[0], $params['langpaynow']);
    }
    $html = paygatedotto_description_html('paygatedottocustom') . '<div class="paygatedotto-providers"><p>Choose how you want to pay:</p>';
    foreach ($offeredProviders as $i => $offered) {
        $html .= '<a href="' . htmlspecialchars($paymentUrls[$i], ENT_QUOTES) . '" class="btn btn-primary btn-block" style="display:block;margin:0 auto 8px;max-width:320px;" rel="noreferrer">' . htmlspecialchars($offered['name'], ENT_QUOTES) . '</a>';
    }
    return $html . '</div>';
}

function paygatedottocustom_activate()
{
    // You can customize activation logic if needed
    return array('status' => 'success', 'description' => 'paygatedottocustom gateway activated successfully.');
}

function paygatedottocustom_upgrade($vars)
{
    // You can customize upgrade logic if needed
}

function paygatedottocustom_output($vars)
{
    // Output additional information if needed
}

function paygatedottocustom_error($vars)
{
    // Handle errors if needed
}
