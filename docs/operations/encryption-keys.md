# Encryption keys: per-workspace data keys

Sprint 54C ([ADR-0153](../adr/0153-files-payroll-keys-backups.md)). Who does this: HQ owners, always two people for anything that changes a key.

## What's where

| Key                 | What it does                                                             | Where it lives                                                    |
| ------------------- | ------------------------------------------------------------------------ | ----------------------------------------------------------------- |
| `UWH_DATA_KEK`      | Wraps (encrypts) every workspace's data key                              | The cell's secret store (`uwh-secrets`) and HQ's offline key safe |
| Workspace data keys | Encrypt that workspace's tax, ID and bank numbers and connection secrets | `tenant_keys`, wrapped by the KEK; never stored unwrapped         |
| `APP_KEY`           | Sessions, cookies, signed links, and values from before Sprint 54C       | The cell's secret store                                           |

A database copy alone opens nothing. A database copy plus `APP_KEY` opens only values not yet moved over. You need the database **and** `UWH_DATA_KEK` to read workspace secrets.

## First switch-on (each cell)

1. Make the key on an HQ laptop, never on a server: `openssl rand -base64 32`.
2. Store it twice: in the cell's `uwh-secrets` as `UWH_DATA_KEK=base64:<value>`, and in HQ's offline key safe (two sealed copies, different places).
3. Deploy. New and changed values are now encrypted per workspace.
4. Move older values over (safe to run again, rewrites only what isn't on the current key):

   ```bash
   kubectl exec deploy/uwh-worker -- php artisan security:reencrypt
   ```

5. Check one workspace: `select left(bank_account, 6) from pay_employees limit 5;` as the owner role inside that workspace's context should show `tk1:1:`.

## Rotate a workspace's data key

When a workspace's key may have been exposed, or yearly:

```bash
kubectl exec deploy/uwh-worker -- php artisan security:reencrypt --rotate --group=<group id>
```

This makes key version N+1 and re-encrypts every value onto it. Older versions stay in `tenant_keys` (wrapped) so a restored backup can still be read.

## Rotate the KEK

The KEK only wraps data keys, so rotating it doesn't touch customer data:

1. Make the new KEK and store it in the key safe.
2. Run the re-wrap during a quiet hour (a one-off script: unwrap each `tenant_keys` row with the old KEK, wrap with the new one, in one transaction per cell).
3. Swap `UWH_DATA_KEK` in the secret store and restart the app.
4. Keep the old KEK in the key safe for as long as backups made under it are kept (35 days).

## Losing the KEK

Without it, encrypted values can't be read; everything else still works. That's why there are two offline copies. If both were lost, the affected secrets must be entered again: people reconnect their mailboxes and bank feeds, and payroll re-captures tax, ID and bank numbers.
