# Connect a WhatsApp Business number

For company admins. About 15 minutes the first time.

## What you need

- A Meta Business account (business.facebook.com) for your company.
- A phone number for WhatsApp Business that is **not** in use on the WhatsApp or WhatsApp Business app (or moved off it first).

## Steps

1. In **Meta Business Manager**, open **WhatsApp Manager → API setup** and add your number. Meta sends a code to verify it.
2. Copy the **Phone number ID** and the **WhatsApp Business Account ID**.
3. In **Business settings → Users → System users**, add a system user (Admin), assign it your WhatsApp account with full control, and **Generate token** with the permissions `whatsapp_business_messaging` and `whatsapp_business_management`. Choose "Never expire". Copy the token.
4. In Unified Work Hub, open **Inbox settings → Connect a WhatsApp Business number**, choose the company, paste the three values and press **Connect WhatsApp**.
5. Send a WhatsApp to your number from your own phone. It appears in the Inbox within seconds.

## Templates

After 24 hours without a message from the customer, WhatsApp only allows **approved templates**. Create them in **WhatsApp Manager → Message templates** (category "Utility" for job updates). For automatic job updates, write a template such as:

> Hi! Your job {{1}} is now: {{2}}. Reply here if you have any questions.

Then in **Inbox settings**, next to the number, choose it under "Tell clients about their job with".

## Good to know

- Replies within 24 hours of the customer's last message are free. Templates are charged by Meta to your Meta account.
- The token is stored encrypted and never shown again. To change it, connect the number again.
