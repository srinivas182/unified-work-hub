output "cell" {
  value = module.cell
}

output "registry_endpoint" {
  value = digitalocean_container_registry.this.endpoint
}
