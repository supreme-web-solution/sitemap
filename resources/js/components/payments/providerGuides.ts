/**
 * Plain-language help for connecting each card payment provider.
 * Shown under each key field and in the "How to get this" pop-up.
 */
export interface PaymentProviderGuide {
    /** Where the customer finds the key, as a link text. */
    keyLabel: string;
    /** The page where the key is copied from. */
    keyUrl: string;
    /** One short sentence shown directly under the field. */
    note: string;
    /** Numbered steps for the pop-up. */
    steps: string[];
    /** Optional webhook section for the pop-up. */
    webhook?: { url: string; label: string; note: string };
}

export const paymentProviderGuides: Record<string, PaymentProviderGuide> = {
    stripe: {
        keyLabel: 'Stripe API keys',
        keyUrl: 'https://dashboard.stripe.com/apikeys',
        note: 'Copy the secret key from Stripe. It starts with sk_live_.',
        steps: [
            'Log in to your Stripe Dashboard.',
            'Open Developers → API keys. The link below goes straight there.',
            'Make sure the switch at the top says Live, not Test.',
            'Under "Secret key", click Reveal live key and copy the whole key.',
            'Paste it in the Secret key box here.',
        ],
        webhook: {
            url: 'https://dashboard.stripe.com/webhooks',
            label: 'Stripe webhooks',
            note: 'Optional. In Stripe, go to Developers → Webhooks → Add endpoint. Use the webhook address that appears on this card after you connect and choose checkout.session.completed. Stripe then shows a signing secret that starts with whsec_. Paste it in the Webhook box.',
        },
    },
    paystack: {
        keyLabel: 'Paystack API keys',
        keyUrl: 'https://dashboard.paystack.com/#/settings/developer',
        note: 'Copy the live secret key from Paystack. It starts with sk_live_.',
        steps: [
            'Log in to your Paystack Dashboard.',
            'Open Settings → API Keys & Webhooks. The link below goes straight there.',
            'Make sure you are on Live keys, not Test keys.',
            'Copy the Secret key and paste it in the Secret key box here.',
        ],
        webhook: {
            url: 'https://dashboard.paystack.com/#/settings/developer',
            label: 'Paystack API keys & webhooks',
            note: 'Optional. On the same Settings → API Keys & Webhooks page, add the webhook address that appears on this card after you connect.',
        },
    },
    flutterwave: {
        keyLabel: 'Flutterwave API keys',
        keyUrl: 'https://dashboard.flutterwave.com/settings/apis',
        note: 'Copy the live secret key from Flutterwave. It starts with FLWSECK-.',
        steps: [
            'Log in to your Flutterwave Dashboard.',
            'Open Settings → API keys. The link below goes straight there.',
            'Make sure you are on live keys, not test keys.',
            'Copy the Secret key and paste it in the Secret key box here.',
        ],
        webhook: {
            url: 'https://dashboard.flutterwave.com/settings/webhooks',
            label: 'Flutterwave webhooks',
            note: 'Optional. On the Settings → Webhooks page, set the webhook address that appears on this card after you connect, then copy the Secret hash into the Webhook hash box.',
        },
    },
    paypal: {
        keyLabel: 'PayPal developer apps',
        keyUrl: 'https://developer.paypal.com/dashboard/applications/live',
        note: 'Create an app in PayPal, then copy its Client ID and Secret. Use the sandbox page for test money.',
        steps: [
            'Log in at developer.paypal.com with your PayPal business account.',
            'Open Apps & Credentials. The link below goes straight to the live apps.',
            'Click Create App, give it a name, and choose the Merchant option.',
            'Copy the Client ID and the Secret. Paste them in the boxes here.',
            'Choose Live for real payments, or Sandbox for testing, in the Mode box.',
        ],
        webhook: {
            url: 'https://developer.paypal.com/dashboard/applications/live',
            label: 'PayPal app webhooks',
            note: 'Optional. Open your app, go to Webhooks → Add webhook, paste the webhook address that appears on this card after you connect, and copy the Webhook ID into the Webhook ID box.',
        },
    },
};
