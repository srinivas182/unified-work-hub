output "control_plane" {
  value = module.control_plane
}

output "cell_za_1" {
  value = module.cell_za_1
}

output "offsite_backup_bucket" {
  value = module.offsite_backup.bucket
}

output "offsite_backup_writer_access_key_id" {
  value = module.offsite_backup.writer_access_key_id
}

output "offsite_backup_writer_secret_access_key" {
  value     = module.offsite_backup.writer_secret_access_key
  sensitive = true
}
