output "kubernetes_cluster_id" {
  value = digitalocean_kubernetes_cluster.this.id
}

output "kubernetes_endpoint" {
  value = digitalocean_kubernetes_cluster.this.endpoint
}

output "postgres_private_host" {
  value = digitalocean_database_cluster.postgres.private_host
}

output "postgres_port" {
  value = digitalocean_database_cluster.postgres.port
}

output "valkey_private_host" {
  value = digitalocean_database_cluster.valkey.private_host
}

output "files_bucket" {
  value = digitalocean_spaces_bucket.files.name
}

output "files_endpoint" {
  value = digitalocean_spaces_bucket.files.bucket_domain_name
}

output "brand_bucket" {
  value = digitalocean_spaces_bucket.brand.name
}

output "brand_cdn_endpoint" {
  value = digitalocean_cdn.brand.endpoint
}

output "backups_bucket" {
  value = digitalocean_spaces_bucket.backups.name
}
