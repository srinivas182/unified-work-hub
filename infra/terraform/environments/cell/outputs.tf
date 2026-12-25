output "kubernetes_cluster_id" {
  value = module.cell.kubernetes_cluster_id
}

output "postgres_private_host" {
  value = module.cell.postgres_private_host
}

output "valkey_private_host" {
  value = module.cell.valkey_private_host
}

output "files_bucket" {
  value = module.cell.files_bucket
}
