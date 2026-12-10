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

function paygatedottohosted_MetaData()
{
    return array(
        'DisplayName' => 'PayGate.to Card Hosted',
        'DisableLocalCreditCardInput' => true,
    );
}

function paygatedottohosted_config()
{
    return array(
        'FriendlyName' => array(
            'Type' => 'System',
            'Value' => 'PayGate.to Card Hosted',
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
            'Description' => 'Your free dedicated API endpoint from <a href="https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint" target="_blank" rel="noopener">paygate.to</a>, e.g. api-yourshop-1a2b&hellip;.paygate.to, or your own API domain, used for wallet and conversion calls. Leave empty only if your Custom Domain above also serves the API. The shared api.paygate.to is no longer accepted.',
        ),
        'wallet_address' => array(
            'FriendlyName' => 'USDC Polygon Wallet Address',
            'Type' => 'text',
            'Description' => 'Insert your USDC (Polygon) wallet address to receive instant payouts. Payouts may be sent in ETH or USDC or USDT (Polygon or BEP-20) or POL native token. Same wallet should work to receive all. Make sure you use a self-custodial wallet to receive payouts.',
        ),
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
    );
}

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

function paygatedottohosted_config_validate($params)
{
    paygatedotto_validate_domains($params);
}

function paygatedottohosted_link($params)
{
    $walletAddress = $params['wallet_address'];
    $customDomain = paygatedotto_checkout_host($params);
    $amount = $params['amount'];
    $invoiceId = $params['invoiceid'];
	$email = $params['clientdetails']['email'];
    $systemUrl = rtrim($params['systemurl'], '/');
    $redirectUrl = $systemUrl . '/modules/gateways/callback/paygatedottohosted.php';
	$invoiceLink = $systemUrl . '/viewinvoice.php?id=' . $invoiceId;
	$paygatedotto_paygatedottohostedio_currency = $params['currency'];
	// Callback signed with a secret kept only in this WHMCS database (see paygatedotto/lib.php).
	require_once __DIR__ . '/paygatedotto/lib.php';
	$sig = paygatedotto_cb_sig($invoiceId);
	$callback_URL = $redirectUrl . '?invoice_id=' . $invoiceId . '&sig=' . $sig;
	$paygatedotto_paygatedottohostedio_final_total = $amount;
    if (paygatedotto_api_host($params) === '' || paygatedotto_checkout_host($params) === '') {
        return "Error: This payment method is not set up yet. Please choose another payment method or contact us.";
    }
				
$paygatedotto_paygatedottohostedio_gen_wallet = paygatedotto_http_get('https://' . paygatedotto_api_host($params) . '/control/wallet.php?address=' . $walletAddress .'&callback=' . urlencode($callback_URL));


	$paygatedotto_paygatedottohostedio_wallet_decbody = json_decode($paygatedotto_paygatedottohostedio_gen_wallet, true);

 // Check if decoding was successful
    if ($paygatedotto_paygatedottohostedio_wallet_decbody && isset($paygatedotto_paygatedottohostedio_wallet_decbody['address_in'])) {
        // Store the address_in as a variable
        $paygatedotto_paygatedottohostedio_gen_addressIn = $paygatedotto_paygatedottohostedio_wallet_decbody['address_in'];
        $paygatedotto_paygatedottohostedio_gen_polygon_addressIn = $paygatedotto_paygatedottohostedio_wallet_decbody['polygon_address_in'];
		$paygatedotto_paygatedottohostedio_gen_callback = $paygatedotto_paygatedottohostedio_wallet_decbody['callback_url'];
		
		
		 // Update the invoice description to include address_in
            $invoiceDescription = "Payment reference number: $paygatedotto_paygatedottohostedio_gen_polygon_addressIn";

            // Update the invoice notes, without overwriting notes the admin wrote
            $invoice = localAPI("GetInvoice", array('invoiceid' => $invoiceId), null);
            $currentNotes = isset($invoice['notes']) ? trim((string) $invoice['notes']) : '';
            if ($currentNotes !== $invoiceDescription && ($currentNotes === '' || strpos($currentNotes, 'Payment reference number: ') === 0)) {
                localAPI("UpdateInvoice", array('invoiceid' => $invoiceId, 'notes' => $invoiceDescription));
            }

		
		
    } else {
return "Error: Payment could not be processed, please try again (wallet address error)";
    }
	
	
        $paymentUrl = 'https://' . $customDomain . '/pay.php?address=' . $paygatedotto_paygatedottohostedio_gen_addressIn . '&amount=' . $paygatedotto_paygatedottohostedio_final_total . '&email=' . urlencode($email) . '&currency=' . $paygatedotto_paygatedottohostedio_currency . '&domain=' . rawurlencode($customDomain);

        return paygatedotto_description_html('paygatedottohosted') . paygatedotto_pay_button($paymentUrl, $params['langpaynow']);
}

function paygatedottohosted_activate()
{
    // You can customize activation logic if needed
    return array('status' => 'success', 'description' => 'paygatedottohosted gateway activated successfully.');
}

function paygatedottohosted_upgrade($vars)
{
    // You can customize upgrade logic if needed
}

function paygatedottohosted_output($vars)
{
    // Output additional information if needed
}

function paygatedottohosted_error($vars)
{
    // Handle errors if needed
}
