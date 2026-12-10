# Instant Payment Gateway WHMCS
Instant WHMCS payment gateway to accept credit or debit cards or Google Pay or Apple Pay. Instant payouts to USDC wallet.

> 🪙 **Want crypto too?** Our free [WHMCS crypto module](https://paygate.to/crypto-payment-gateway-no-kyc-instant-payouts/whmcs/) is the only crypto payment gateway with instant payouts for Solana, Monero, Zcash and Bitcoin.

## Features

- Accept **Visa, Mastercard, Apple Pay, Google Pay**, SEPA and local bank transfers.
- **Instant approval**: no sign up, no merchant account, no API keys and no KYC for you.
- **Instant payouts** to your own USDC (Polygon) wallet with every payment.
- **Zero chargebacks**: all payments are final.
- Multi-provider hosted payment page that picks the best provider for each customer's country, or only the providers you tick from PayGate.to's live provider list (custom provider mode).
- Payment confirmations signed by PayGate.to and verified by the module: orders are updated automatically.
- Requires your own checkout domain and a free dedicated API endpoint ([custom domain guide](https://paygate.to/white-label-api-custom-domain-guide/)). The shared api.paygate.to and checkout.paygate.to no longer accept store payments.
- No domain name? Use the free `workers.dev` address of a Cloudflare worker as your checkout domain, for example `paygate-api.your-subdomain.workers.dev` ([no-domain setup with screenshots](https://paygate.to/white-label-api-custom-domain-guide/#no-domain)).
- Fees: **1% + provider fees**.

📘 **Step-by-step guide:** [https://paygate.to/instant-payment-gateway/whmcs/](https://paygate.to/instant-payment-gateway/whmcs/)

![Card gateway settings in WHMCS: Custom Domain, API Domain and USDC Polygon Wallet Address](screenshots/settings.png)

## Requirements

- WHMCS with admin access, and FTP/SFTP or your hosting File Manager. Tested on WHMCS 9.1.
- PHP with cURL and OpenSSL
- Your WHMCS **System URL** set to your public https address (payment confirmations are sent there)
- A USDC (Polygon) wallet address
- A free [dedicated API endpoint](https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint) and your own checkout domain, or the free `workers.dev` address of a Cloudflare worker if you have no domain ([custom domain guide](https://paygate.to/white-label-api-custom-domain-guide/), [no-domain setup](https://paygate.to/white-label-api-custom-domain-guide/#no-domain)).

## Installation

1. **Get your payout wallet.** Card payments are paid out to a **USDC wallet on Polygon** (an address that starts with `0x`). Payouts may arrive as USDC, USDT (Polygon or BEP-20), ETH or POL, and the same address receives all of them. Use a **self-custodial wallet** you control (Trust Wallet, MetaMask or a hardware wallet). **Never use an exchange deposit address**, and never paste the USDC token contract address.
2. **Download** [WHMCS-Instant-Payment-Gateway-main.zip](https://github.com/paygate-to/WHMCS-Instant-Payment-Gateway/archive/refs/heads/main.zip) and unzip it.
3. **Upload the `modules` folder** from inside the unzipped folder into your **WHMCS root** (the folder with `configuration.php`), merging it with your existing `modules` folder:

   ```
   WHMCS-Instant-Payment-Gateway-main/      <whmcs root>/
   └── modules/            ── upload ──►    └── modules/gateways/
                                                ├── paygatedottohosted.php
                                                ├── paygatedottocustom.php
                                                ├── paygatedotto/        (security library, PayGate key)
                                                ├── paygatedottohosted/  (logo)
                                                ├── paygatedottocustom/  (logo)
                                                └── callback/
                                                    ├── paygatedottohosted.php
                                                    └── paygatedottocustom.php
   ```

   Do not upload it into `modules/gateways`, or the files end up one level too deep.
4. **Activate**: open **Configuration › System Settings › Payment Gateways** and click **Visit Apps & Integrations**. Search for `paygate`, click **PayGate.to Card Hosted** (recommended) and/or **PayGate.to Card Custom**, then **Activate**. In older WHMCS versions use the **All Payment Gateways** tab on the same page (WHMCS 7: **Setup › Payments › Payment Gateways**) and click **PayGate.to Card Hosted** or **PayGate.to Card Custom** (older module versions are listed as `paygatedottohosted` and `paygatedottocustom`).
5. **Configure** and click **Save Changes**:

   | Field | What to enter |
   |---|---|
   | Display Name (WHMCS) | The name clients see. New installs start with the module name; change it to, for example, "Credit / Debit Card" |
   | Description | Shown on the invoice above the **Pay Now** button |
   | Custom Domain | Required: your own checkout domain, e.g. `checkout.yourdomain.com` |
   | API Domain | Your free dedicated API endpoint (`api-….paygate.to`) or your own API domain. Required unless your Custom Domain also serves the API |
   | USDC Polygon Wallet Address (required) | Your Polygon address (`0x...`) |
   | Fees Tolerance | How far below the invoice total a payment may be before it is not accepted, default 40% |
   | Payment providers (custom mode) | Tick one or more providers. The list, each provider's status and its minimum are loaded live from PayGate.to every time you open the settings; disabled providers cannot be ticked |
   | Minimum Invoice Amount (USD) (custom mode) | Default 15. Each provider's own minimum is checked too |

   In custom mode, with one provider ticked the client goes straight to it; with several, the invoice shows **Choose how you want to pay** with a button per provider. Providers below their own minimum for that invoice, or disabled right now, are not shown. If you use both card gateways, give them different Display Names.

6. **Test** with an invoice: the client clicks **Pay Now** and pays on the secure card page. After placing an order, clients are sent straight to the payment page (custom mode with several providers: to the invoice, to choose one). When the payment is confirmed, the invoice is marked **Paid** automatically.

   ![A WHMCS invoice with the Pay Now button](screenshots/invoice.png)

Every confirmation is also listed under **Billing › Gateway Log**: Successful, Underpaid (below your Fees Tolerance, the invoice stays unpaid) or Rejected (not a genuine PayGate.to confirmation). The payment appears in the invoice Ledger as `paygatedottohosted_payment_0x…` (the payout transaction).

![A paid WHMCS invoice](screenshots/paid.png)

**Updating:** upload the `modules` folder again, overwriting the old files (include the new `paygatedotto` folder). Settings are kept and invoices created before the update still settle. In custom mode, the provider you entered as **Custom Provider Tag** keeps being used, and is pre-ticked in the new provider list, until you tick providers and save.

## Troubleshooting

- **Gateway not listed**: check that `modules/gateways/paygatedottohosted.php` is directly inside your WHMCS root.
- **Deactivate does nothing (WHMCS 9)**: versions before November 2026 could not be deactivated. Upload the latest `modules` folder and try again.
- **Invoice stays Unpaid**: check the System URL and that `/modules/gateways/callback/` is reachable (no password, IP allow-list or maintenance mode). See [WHMCS troubleshooting](https://paygate.to/whmcs-payment-gateway-troubleshooting/).
- **Minimum amounts** vary by provider (about $1 to $30): [see the minimums](https://paygate.to/instant-payment-gateway/#minimumorder).

Full product page: [https://paygate.to/instant-payment-gateway/](https://paygate.to/instant-payment-gateway/) · Support: [Telegram](https://t.me/PayGate_to)
