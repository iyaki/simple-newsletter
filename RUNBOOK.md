# Deployment Runbook

Step-by-step deployment and maintenance procedures for Simple Newsletter.

## Initial Setup

1. **Copy files to server**
   ```bash
   scp compose-prod.yaml .env.example user@server:/path/to/deploy/
   ```

2. **Generate SECRET_KEY**
   ```bash
   openssl rand -hex 32
   ```
   Save this value in `.env`

3. **Create data directory**
   ```bash
   mkdir -p data
   chmod 755 data
   ```

4. **Configure environment**
   Create `.env` with:
   ```bash
   SECRET_KEY=<generated-above>
   SMTP_HOST=<your-smtp-host>
   SMTP_PORT=587
   SMTP_USER=<username>
   SMTP_PASSWORD=<password>
   SMTP_ENCRYPTION=tls
   SMTP_ALLOW_SELF_SIGNED=false
   EMAIL_FROM=newsletter@example.com
   EMAIL_REPLY_TO=noreply@example.com
   URI_SELF=https://your-domain.com
   SERVER_NAME=your-domain.com
   ```

5. **Verify Caddyfile**
   Ensure `Caddyfile` has:
   ```
   frankenphp {
       php_ini auto_prepend_file /app/libs/bootstrap.php
   }
   ```

## Deploy

```bash
docker compose -f compose-prod.yaml up --wait --pull always
```

## Verify

```bash
# Check container status
docker compose ps

# Check HTTP endpoint
curl -I https://your-domain.com

# Check logs
docker compose logs -f
```

Expected: HTTP 200, no error logs.

## Cron Setup

Newsletter delivery runs hourly. Add to server crontab (`crontab -e`):

```bash
15 * * * * docker exec simple-newsletter php /app/bin/send-newsletters.php >> /var/log/send-newsletters.log 2>&1
```

Verify cron job:
```bash
grep send-newsletters /var/log/cron
```

## Maintenance

### View logs

```bash
# Follow all logs
docker compose logs -f

# Follow specific service
docker compose logs -f simple-newsletter

# Last 100 lines
docker compose logs --tail=100
```

### Manual newsletter send

Trigger delivery outside of cron:
```bash
docker exec simple-newsletter php /app/bin/send-newsletters.php
```

### Check database

```bash
# Enter container shell
docker exec -it simple-newsletter sh

# Query SQLite
sqlite3 /app/data/database.sqlite3

# Example queries
SELECT count(*) FROM feeds;
SELECT count(*) FROM subscriptions WHERE confirmed = 1;
```

### Database backup

```bash
# Simple copy (while container running - SQLite handles this)
docker exec simple-newsletter cp /app/data/database.sqlite3 /backup/db-$(date +%F).sqlite3

# Or use SQLite backup API for safe online backup
docker exec simple-newsletter sqlite3 /app/data/database.sqlite3 ".backup '/backup/db-$(date +%F).sqlite3'"
```

### Restore database

```bash
# Stop container
docker compose -f compose-prod.yaml stop

# Restore backup
docker exec simple-newsletter cp /backup/db-YYYY-MM-DD.sqlite3 /app/data/database.sqlite3

# Restart container
docker compose -f compose-prod.yaml start
```

### Update dependencies

```bash
# Update composer dependencies (in dev environment)
devenv shell -- composer update

# Publish updated image (CI does this automatically on green main; manual path)
devenv shell -- scripts/build-push.sh

# Redeploy
docker compose -f compose-prod.yaml up --wait --pull always
```

### Update application code

```bash
# Pull latest changes (if using git on server)
git pull origin main

# Rebuild and redeploy
docker compose -f compose-prod.yaml up --wait --pull always
```

## Troubleshooting Deployment

### Container exits immediately

```bash
# Check logs
docker compose logs

# Common causes:
# - Missing .env file
# - Invalid SMTP credentials
# - Port already in use
```

### SMTP not working

1. Verify `.env` has correct SMTP credentials
2. Test connection from server:
   ```bash
   telnet <SMTP_HOST> <SMTP_PORT>
   ```
3. Check `SMTP_ENCRYPTION` matches provider requirements (tls/ssl)
4. For self-signed certs: `SMTP_ALLOW_SELF_SIGNED=true`

### Database errors

```bash
# Check file permissions
ls -la data/

# Fix if needed
chmod 644 data/database.sqlite3
chmod 755 data/
```

### Failed health checks

```bash
# Check container logs
docker compose logs simple-newsletter

# Manual health check
curl -f http://localhost:80/health
```

## Outlook/Hotmail Deliverability

Outgoing newsletters leave the app → `maddy:587` (DKIM-signed, HELO `mx.simple-newsletter.com`) → recipient MX, from IP `149.50.140.33`. Host Postfix is separate: it only handles local/cron mail and the `postmaster` mailbox below.

### Symptom

Hotmail/Outlook rejects the VPS IP with `550 5.7.1 ... S3150` (blocklist, IP reputation — not an authentication failure; auth rejections are `5.7.515`). Gmail and others accept. A rejected delivery does not advance `feeds.last_update`, so a stale `last_update` on a subscribed feed means a failed delivery. Check:

```bash
ssh simple-newsletter 'docker logs --timestamps --since 26h apps-maddy-1 2>&1 | grep -iE "hotmail|outlook"'
```

### Mitigation (state as of 2026-12-23)

1. **Microsoft delisting request** (ticket `01MAFBZEJPDRXEH1DH1AZC65BF`): marked "Mitigated" on 2026-12-22 (conditional, low daily limits, 24-48h propagation).
2. **SNDS** (<https://sendersupport.olc.protection.outlook.com/snds>): the IP `149.50.140.33` was authorized by approving the request mailed to the postmaster address. Check *Filter result*, *Complaint rate* and *Trap hits* (data takes 24-48h to appear). Enable **JMRP** for the IP so complaints reach the postmaster mailbox.
3. **DNS** (verified): SPF `v=spf1 include:_spf.mx.cloudflare.net ip4:149.50.140.33 ip6:2800:6c0:5::1081 ~all`, DKIM selector `default`, DMARC `p=quarantine; rua=mailto:me@iyaki.ar`. The app sends `List-Unsubscribe` + `List-Unsubscribe-Post: One-Click`.
4. **Open to DonWeb**: PTR of both IPs is `vps-4071434-x.dattaweb.com` but Maddy HELOs as `mx.simple-newsletter.com`; ask DonWeb to set the PTR to `mx.simple-newsletter.com`.

### Postmaster mailbox: `postmaster@vps-4071434-x.dattaweb.com`

Microsoft (SNDS, support) mails this address, so the VPS must accept inbound SMTP for the FQDN.

1. **Open inbound TCP 25 in the DonWeb control panel firewall** (rule: TCP/25, source `0.0.0.0/0`, plus `::/0` if IPv6 is filtered). The server itself has no firewall (`ufw` inactive, iptables INPUT ACCEPT); without the panel rule, connections to port 25 time out. Verify from outside (e.g. MXToolbox SMTP Test → `vps-4071434-x.dattaweb.com`): banner must be `220 vps-4071434-x ESMTP Postfix`.
2. **Postfix** (host, not containerized): `mydestination` must include the FQDN, otherwise RCPT fails with `Relay access denied`:
   ```bash
   postconf -e 'mydestination = $myhostname, vps-4071434-x.dattaweb.com, vps-4071434-x, localhost.localdomain, localhost'
   postfix reload
   ```
   Already set: `myhostname = vps-4071434-x`, `relayhost = [200.58.104.74]:25` (DonWeb relay), `smtpd_relay_restrictions = permit_mynetworks permit_sasl_authenticated defer_unauth_destination` (not an open relay).
3. **Alias**: keep the mail on the server; do not forward it to Gmail. DonWeb's relay rejects forwarded Microsoft mail as spam (`550-5.7.1 High probability of spam (16.1)`), the bounce is sent back to Microsoft and the message is lost.
   ```bash
   sed -i '/^postmaster:/d' /etc/aliases
   echo 'postmaster: root' >> /etc/aliases
   newaliases
   ```
4. **Read it**: messages land in `/var/mail/root` (shared with cron output):
   ```bash
   grep -n "^From " /var/mail/root | grep -i outlooksupport
   sed -n '<line>,$p' /var/mail/root | less
   ```
5. **Verify**:
   ```bash
   postmap -q postmaster hash:/etc/aliases   # root
   grep -E "to=<postmaster@vps-4071434-x.dattaweb.com>" /var/log/mail.log | tail
   ```
   `status=sent (delivered to mailbox)` is success.

If inbound port 25 cannot be opened, use `postmaster@simple-newsletter.com` with a forward at the DNS/mail provider instead.

## Rollback

If deployment fails:

```bash
# Stop and remove
docker compose -f compose-prod.yaml down

# Restore previous backup
docker exec simple-newsletter cp /backup/db-YYYY-MM-DD.sqlite3 /app/data/database.sqlite3

# Redeploy previous version
git checkout <previous-commit>
devenv shell -- scripts/build-push.sh
docker compose -f compose-prod.yaml up --wait --pull always
```

## Environment Variables Reference

| Variable | Required | Description |
|----------|----------|-------------|
| `SECRET_KEY` | Yes | HMAC secret for tokens (`openssl rand -hex 32`) |
| `SMTP_HOST` | Yes | SMTP relay hostname |
| `SMTP_PORT` | Yes | SMTP port (typically 587 for TLS) |
| `SMTP_USER` | Yes | SMTP username |
| `SMTP_PASSWORD` | Yes | SMTP password |
| `SMTP_ENCRYPTION` | No | `tls` (default) or `ssl` |
| `SMTP_ALLOW_SELF_SIGNED` | No | Accept self-signed certs (`true`/`false`) |
| `EMAIL_FROM` | Yes | From address for emails |
| `EMAIL_REPLY_TO` | Yes | Reply-to address |
| `URI_SELF` | Yes | Public base URL (for links) |
| `SERVER_NAME` | Yes | Caddy server name (domain) |
| `SENTRY_DSN` | No | Sentry error tracking DSN |
