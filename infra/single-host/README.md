# Single-server test environment

Runs Unified Work Hub on one Docker host, next to other sites, for testing. Production uses Kubernetes and the Cloudflare Worker edge instead ([production.md](../../docs/operations/production.md)).

**Test data only:** no real personal information until the POPIA safeguards are in place (ADR-0139).

## What runs

| Service                                                    | What it is                                                                                  |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| `cell-web`, `cell-worker`, `cell-scheduler`, `cell-reverb` | The cell: customers' workspaces, background jobs, schedule, live updates                    |
| `cp-web`, `cp-worker`                                      | The control plane: HQ, the workspace finder, the cell directory                             |
| `postgres`                                                 | Two databases: `uwh` (cell) and `uwh_cp` (control plane), with the two-role rule            |
| `valkey`                                                   | Cache, sessions and queues                                                                  |
| `router`                                                   | The edge's routing: `hq.` and `partners.` to the control plane, everything else to the cell |
| `cloudflared`                                              | A Cloudflare Tunnel: public traffic arrives without opening any port on the server          |
| `mailpit`                                                  | Catches every email (nothing is really sent)                                                |

It needs about 1.5 GB of memory when idle and up to 2.8 GB under load. ClamAV is off to save memory.

## Steps

1. **Get the code**

   ```bash
   cd /opt && git clone https://github.com/srinivas182/unified-work-hub.git uwh
   cd /opt/uwh/infra/single-host
   ```

   Once the repository is private, clone with a deploy key or a fine-grained token instead.

2. **Create the secrets**

   ```bash
   ./setup.sh unifiedworkhub.co.za
   ```

   This writes `.env`, `cell.env` and `cp.env` (private, never committed).

3. **Create the Cloudflare Tunnel**
   - Cloudflare dashboard → Zero Trust → Networks → Tunnels → Create a tunnel → Cloudflared, named `uwh-test`.
   - Copy the token from the install command (the long string after `--token`), and put it in `.env` as `CF_TUNNEL_TOKEN=…`.
   - Under **Public hostnames**, add three, each with service `HTTP` and URL `router:80`:
     - `unifiedworkhub.co.za`
     - `*.unifiedworkhub.co.za`
     - (optional) `app.unifiedworkhub.co.za`, if the wildcard is refused.
   - DNS: delete any old `A`/`AAAA` records for the domain and `*` first. If the dashboard doesn't create the wildcard record, add `CNAME *` → `<tunnel id>.cfargotunnel.com`, proxied.

4. **Build and start**

   ```bash
   docker compose build cell-web        # 5 to 15 minutes the first time
   docker compose up -d
   docker compose ps
   ```

   The two `migrate` services run once and exit with code 0; everything else should be `running`.

5. **Register the cell with the control plane**

   ```bash
   docker compose exec cp-web php artisan uwh:cell:register za-1 --region=za --origin=https://za-1.unifiedworkhub.co.za
   docker compose exec cp-web php artisan tinker --execute="App\Modules\ControlPlane\Models\Cell::where('key','za-1')->update(['origin_url'=>'http://cell-web:8080']);"
   ```

   The first command prints a key once; the second points the control plane at the cell inside Docker (the register command only takes an https address, which is what the edge uses in production). Put the key in `cell.env` as `UWH_CONTROL_PLANE_KEY=…`, then:

   ```bash
   docker compose up -d
   ```

6. **Create the first HQ owner**

   ```bash
   docker compose exec cp-web php artisan hq:create-staff you@example.com "Your Name" --role=owner
   ```

   It asks for a password of at least 12 characters. Sign in at `https://hq.unifiedworkhub.co.za`. On this test server the two-step code is always `123456` (`UWH_TEST_TWO_FACTOR_CODE`), so no authenticator app is needed; production never accepts it.

7. **Sign up the first workspace** at `https://app.unifiedworkhub.co.za`. It then lives at `https://<name>.unifiedworkhub.co.za`.

## Reading the emails

Mailpit listens on the server only. From your computer:

```bash
ssh -L 8025:127.0.0.1:8025 root@<server ip>
```

Then open http://localhost:8025.

## Client emails to the forwarding address

A mailbox's forwarding address (`<workspace>.<token>@in.<domain>`) needs Cloudflare to receive the email and pass it on. On this server a small Worker does that, using the same code as the production edge ([email-only.ts](../../apps/edge/src/email-only.ts)). The router lets exactly one internal path through (`POST /internal/v1/inbox/inbound`); the server accepts it only when it is signed with `UWH_EDGE_KEY` and less than five minutes old, and refuses a repeat.

It's set up from GitHub, with no login to Cloudflare or the server (see “Server jobs” below):

1. In Cloudflare, **My Profile → API Tokens → Create Token → Create Custom Token**, with:
   - Account → **Workers Scripts → Edit**
   - Zone → **Email Routing Rules → Edit**, Zone → **DNS → Edit**, Zone → **Zone → Read**
   - Zone resources: **Include → Specific zone → unifiedworkhub.co.za** only.
2. In GitHub, **Settings → Environments → test → Add environment secret**: `CLOUDFLARE_API_TOKEN`.
3. **Actions → Server job → Run workflow → email-worker.** It deploys the worker ([wrangler.email.toml](../../apps/edge/wrangler.email.toml)), gives it `UWH_EDGE_KEY` straight from the server (the key never leaves the server otherwise), turns on Email Routing for `in.<domain>` only and sends the catch-all to the worker. A catch-all already sending mail elsewhere is left alone, and the job says so.

Test: in the workspace, Inbox → Settings shows the forwarding address. Send an email to it from Gmail; within a minute it's in the Inbox and, if the mailbox makes tickets, a ticket. An address with an unknown token bounces with "Unknown address."

## Server jobs

Jobs that used to need a login run from **GitHub → Actions → Server job → Run workflow**. They use the deploy key, which can only run `deploy.sh`; `deploy.sh` accepts `job <name>` for the fixed list in [jobs.sh](jobs.sh) and refuses anything else. Secrets travel on standard input, never as arguments, and are never printed.

| Job                  | What it does                                                                                                                                                                       | Needs (test environment secret) |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------- |
| `status`             | Shows the running code, each container's state, and whether both sides answer.                                                                                                     | nothing                         |
| `sample-password`    | Gives the sample acceptance accounts (`@example.invalid` only, never production) one password.                                                                                     | `TEST_ACCOUNTS_PASSWORD`        |
| `sample-group-owner` | Adds Muzi Sample (`muzi.sample@example.invalid`) as group owner of the acceptance workspace with the same password; again just resets it. Never production.                        | `TEST_ACCOUNTS_PASSWORD`        |
| `email-check`        | Read only: where Cloudflare sends emails for `in.<domain>` (routing, catch-all, workers, MX) and how many emails reached the server in 48 hours, with refusals. No email contents. | `CLOUDFLARE_API_TOKEN`          |
| `inbox-addresses`    | Gives every workspace and company its readable email address (`gatsheni-holdings@in.<domain>`, ADR-0162); safe to run again.                                                       | none                            |
| `sample-packages`    | Puts Starter, Growth and Business on sale, adds three add-ons and sets the 30-day trial (Business, then Starter). Never production; existing packages are left alone.              | none                            |
| `hq-packages`        | Prints the packages as HQ's Packages page receives them (read-only; no personal data).                                                                                             | nothing                         |
| `email-worker`       | Deploys the email worker, gives it the edge key and routes `in.<domain>` mail to it (see above).                                                                                   | `CLOUDFLARE_API_TOKEN`          |

## Updating

```bash
cd /opt/uwh && git pull
cd infra/single-host && docker compose build cell-web && docker compose up -d
```

Migrations run by themselves before the new version starts.

## Looking after it

| Task                     | Command                                                                                 |
| ------------------------ | --------------------------------------------------------------------------------------- |
| Logs                     | `docker compose logs -f cell-web cell-worker cp-web`                                    |
| Health                   | `docker compose exec cell-web wget -qO- http://127.0.0.1:8080/api/v1/health`            |
| Database backup          | `docker compose exec postgres pg_dumpall -U uwh_owner \| gzip > uwh-$(date +%F).sql.gz` |
| Stop everything          | `docker compose down` (data stays in the volumes)                                       |
| Start again from nothing | `docker compose down -v` (**deletes all data**)                                         |

## Differences from production

- No Worker edge: visitors' addresses aren't signed, so limits per address see the router's address. Limits per account still work.
- No ClamAV, no off-site backups, no S3: files are kept on the server in Docker volumes.
- One server: no high availability.

## Automatic deploys

After this is set up, every merge to `main` deploys itself: GitHub runs `.github/workflows/deploy-test.yml`, which connects to the server with a key that can only run `deploy.sh`. The script pulls `main`, rebuilds, starts the stack, checks health, and goes back to the previous version if the new one is not healthy. Changes to docs only don't deploy. The log is in `/var/log/uwh/deploy.log`.

One-time set-up on the server (as root):

```bash
chmod +x /opt/uwh/infra/single-host/deploy.sh
ssh-keygen -t ed25519 -N '' -C github-deploy -f /root/.ssh/uwh_github_deploy
echo "command=\"/opt/uwh/infra/single-host/deploy.sh\",no-port-forwarding,no-X11-forwarding,no-agent-forwarding,no-pty $(cat /root/.ssh/uwh_github_deploy.pub)" >> /root/.ssh/authorized_keys
cat /root/.ssh/uwh_github_deploy        # private key -> secret TEST_SERVER_SSH_KEY
ssh-keyscan -t ed25519 206.189.115.210  # -> secret TEST_SERVER_KNOWN_HOSTS
```

In GitHub: Settings → Environments → New environment `test`, then add the secrets `TEST_SERVER_HOST` (the server's IP), `TEST_SERVER_SSH_KEY` and `TEST_SERVER_KNOWN_HOSTS`. Delete the private key file from the server afterwards: `rm /root/.ssh/uwh_github_deploy`.

When the repository becomes private, the server also needs read access to pull: create a second key (`ssh-keygen -t ed25519 -N '' -f /root/.ssh/uwh_repo_read`), add its `.pub` in GitHub under Settings → Deploy keys (read only), and switch the remote: `git -C /opt/uwh remote set-url origin git@github.com:srinivas182/unified-work-hub.git` with a `Host github.com` entry in `/root/.ssh/config` pointing at that key.

Deploy by hand any time: `sudo /opt/uwh/infra/single-host/deploy.sh --force`. Run the workflow from GitHub → Actions → "Deploy to test server" → Run workflow.
