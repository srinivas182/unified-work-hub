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
