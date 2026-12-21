# A cell: one complete, independent copy of the platform (ADR-0002).
# Everything here is standard Kubernetes, PostgreSQL, Redis-protocol and
# S3-compatible storage, so the same layout can be rebuilt on another cloud.

locals {
  tags = concat(["uwh", "cell-${var.name}"], var.tags)
}

resource "digitalocean_vpc" "this" {
  name     = "uwh-${var.name}"
  region   = var.region
  ip_range = var.vpc_ip_range
}

data "digitalocean_kubernetes_versions" "current" {}

resource "digitalocean_kubernetes_cluster" "this" {
  name          = "uwh-${var.name}"
  region        = var.region
  version       = data.digitalocean_kubernetes_versions.current.latest_version
  vpc_uuid      = digitalocean_vpc.this.id
  ha            = var.kubernetes_ha
  auto_upgrade  = true
  surge_upgrade = true
  tags          = local.tags

  maintenance_policy {
    day        = "sunday"
    start_time = "01:00" # UTC: 03:00 in South Africa
  }

  node_pool {
    name       = "default"
    size       = var.kubernetes_node_size
    auto_scale = true
    min_nodes  = var.kubernetes_min_nodes
    max_nodes  = var.kubernetes_max_nodes
    tags       = local.tags
  }
}

# PostgreSQL: row-level security is standard PostgreSQL and is enforced by
# migrations. The application role (no RLS bypass) is created by the
# database bootstrap migration, mirroring infra/docker/postgres/init.
resource "digitalocean_database_cluster" "postgres" {
  name                 = "uwh-${var.name}-pg"
  engine               = "pg"
  version              = "17"
  size                 = var.postgres_size
  region               = var.region
  node_count           = var.postgres_node_count
  private_network_uuid = digitalocean_vpc.this.id
  tags                 = local.tags
}

resource "digitalocean_database_db" "app" {
  cluster_id = digitalocean_database_cluster.postgres.id
  name       = "uwh"
}

resource "digitalocean_database_firewall" "postgres" {
  cluster_id = digitalocean_database_cluster.postgres.id
  rule {
    type  = "k8s"
    value = digitalocean_kubernetes_cluster.this.id
  }
}

# Cache, queues and locks (Redis protocol).
resource "digitalocean_database_cluster" "valkey" {
  name                 = "uwh-${var.name}-valkey"
  engine               = "valkey"
  version              = "8"
  size                 = var.valkey_size
  region               = var.region
  node_count           = 1
  private_network_uuid = digitalocean_vpc.this.id
  tags                 = local.tags
}

resource "digitalocean_database_firewall" "valkey" {
  cluster_id = digitalocean_database_cluster.valkey.id
  rule {
    type  = "k8s"
    value = digitalocean_kubernetes_cluster.this.id
  }
}

# File storage. Private; files are served only via short-lived signed URLs.
resource "digitalocean_spaces_bucket" "files" {
  name   = var.spaces_bucket_name
  region = var.region
  acl    = "private"

  versioning {
    enabled = true
  }
}

# Public brand assets (logos, ADR-0018) behind the CDN. Nothing private goes here.
resource "digitalocean_spaces_bucket" "brand" {
  name   = var.brand_bucket_name
  region = var.region
  acl    = "public-read"
}

resource "digitalocean_cdn" "brand" {
  origin = digitalocean_spaces_bucket.brand.bucket_domain_name
  ttl    = 86400
}

# Our own encrypted nightly database copies, in another region, kept 35 days
# (infra/kubernetes/base/backup.yaml, docs/operations/backups.md).
resource "digitalocean_spaces_bucket" "backups" {
  name   = var.backup_bucket_name
  region = var.backup_region
  acl    = "private"

  versioning {
    enabled = true
  }

  lifecycle_rule {
    id      = "expire-old-backups"
    enabled = true

    expiration {
      days = var.backup_retention_days
    }

    noncurrent_version_expiration {
      days = 7
    }
  }
}

# Alerts: nodes running hot, and the health endpoints from outside.
resource "digitalocean_monitor_alert" "node_cpu" {
  description = "uwh-${var.name}: node CPU above 85% for 10 minutes"
  type        = "v1/insights/droplet/cpu"
  compare     = "GreaterThan"
  value       = 85
  window      = "10m"
  enabled     = true
  tags        = ["cell-${var.name}"]

  alerts {
    email = var.alert_emails
  }
}

resource "digitalocean_monitor_alert" "node_memory" {
  description = "uwh-${var.name}: node memory above 90% for 10 minutes"
  type        = "v1/insights/droplet/memory_utilization_percent"
  compare     = "GreaterThan"
  value       = 90
  window      = "10m"
  enabled     = true
  tags        = ["cell-${var.name}"]

  alerts {
    email = var.alert_emails
  }
}

resource "digitalocean_monitor_alert" "node_disk" {
  description = "uwh-${var.name}: node disk above 85%"
  type        = "v1/insights/droplet/disk_utilization_percent"
  compare     = "GreaterThan"
  value       = 85
  window      = "5m"
  enabled     = true
  tags        = ["cell-${var.name}"]

  alerts {
    email = var.alert_emails
  }
}

resource "digitalocean_uptime_check" "health" {
  count   = var.health_url == null ? 0 : 1
  name    = "uwh-${var.name}-health"
  target  = var.health_url
  type    = "https"
  regions = ["eu_west", "us_east"]
  enabled = true
}

resource "digitalocean_uptime_alert" "health_down" {
  count    = var.health_url == null ? 0 : 1
  name     = "uwh-${var.name}: health check failing"
  check_id = digitalocean_uptime_check.health[0].id
  type     = "down"
  period   = "2m"

  notifications {
    email = var.alert_emails
  }
}

resource "digitalocean_uptime_alert" "health_latency" {
  count      = var.health_url == null ? 0 : 1
  name       = "uwh-${var.name}: health check slower than 1.5s"
  check_id   = digitalocean_uptime_check.health[0].id
  type       = "latency"
  period     = "5m"
  comparison = "greater_than"
  threshold  = 1500

  notifications {
    email = var.alert_emails
  }
}

# Background work (scheduler running, queue keeping up).
resource "digitalocean_uptime_check" "background" {
  count   = var.health_url == null ? 0 : 1
  name    = "uwh-${var.name}-background"
  target  = "${var.health_url}/background"
  type    = "https"
  regions = ["eu_west"]
  enabled = true
}

resource "digitalocean_uptime_alert" "background_down" {
  count    = var.health_url == null ? 0 : 1
  name     = "uwh-${var.name}: scheduler or queue unhealthy"
  check_id = digitalocean_uptime_check.background[0].id
  type     = "down"
  period   = "5m"

  notifications {
    email = var.alert_emails
  }
}
