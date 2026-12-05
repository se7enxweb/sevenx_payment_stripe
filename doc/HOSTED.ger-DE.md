# Stripe Checkout (von Stripe gehostete Zahlungsseite)

Mit `CheckoutMode=hosted` schickt der Shop den Käufer auf Stripes eigene Zahlungsseite (Stripe Checkout), statt das
Payment Element einzubetten. Headless-Frontends brauchen das: `commerce.checkout.confirm` der Exponential-API liefert
`status: payment` und `redirectUrl` (die Adresse der Session), das Frontend schickt den Käufer dorthin.

## Einstellungen

```ini
[Sevenx_Payment_Stripe_Settings]
CheckoutMode=hosted
# wohin Stripe den Käufer zurückschickt; {CHECKOUT_SESSION_ID} und {ORDER_ID} werden eingesetzt.
# Leer: /shop/checkout und /shop/basket dieser Site.
HostedSuccessUrl=https://www.example.com/checkout/done?order={ORDER_ID}
HostedCancelUrl=https://www.example.com/basket
```

Schlüssel wie beim Payment Element (`Mode=live` aus stripe.ini, `Mode=test` aus dem Secret-Speicher). Das
Webhook-Secret ist das Secret `stripe-webhook-secret` (Stripes `whsec_...`), nie eine INI-Datei.

## Ablauf

1. Der Checkout erreicht das Gateway (`shop/checkout` oder `commerce.checkout.confirm`). Es legt eine Checkout Session
   über den auf dem Server berechneten Bestellbetrag an, merkt ihre ID für die Bestellung (`ezsite_data`
   `stripe_checkout_<Bestell-ID>`) und leitet den Käufer dorthin.
2. Der Käufer zahlt bei Stripe und kommt zu `HostedSuccessUrl` zurück.
3. Die Bestellung wird auf einem von zwei Wegen abgeschlossen: der Checkout läuft erneut (die gemerkte Session wird
   bei Stripe abgefragt; bezahlt schließt sie ab, offen leitet erneut dorthin, abgelaufen ergibt eine neue), oder
   Stripe ruft den Webhook `POST /charge/webhook` (`checkout.session.completed`, Signatur geprüft) auf.

Vor dem Bezahlt-Markieren muss die Session `complete` und `paid` sein, die Bestellung in `metadata.order_id` und
`client_reference_id` nennen, den Bestellbetrag haben, und ihr PaymentIntent dieselben Prüfungen bestehen wie beim
Payment Element. Beträge werden nie aus dem Browser oder der Session übernommen, nur verglichen.

## Tests

`phpunit` im Verzeichnis der Erweiterung (`tests/unit/HostedCheckoutTest.php`): Session-Parameter, Prüfungen einer
aufgezeichneten bezahlten Session, die Signaturprüfung des Webhooks, und mit `STRIPE_MOCK_URL` eine Session über
stripe-mock.

## Offen: der Live-Test mit Stripe-Testschlüsseln

Noch nicht gemacht; er wartet auf die Testschlüssel des Inhabers. Schritte wie in [HOSTED.md](HOSTED.md#pending-the-live-test-with-stripe-test-keys).
