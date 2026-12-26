output "bucket" {
  value = aws_s3_bucket.this.bucket
}

output "writer_access_key_id" {
  description = "For the uwh-backup Secret as OFFSITE_ACCESS_KEY_ID."
  value       = aws_iam_access_key.writer.id
}

output "writer_secret_access_key" {
  description = "For the uwh-backup Secret as OFFSITE_SECRET_ACCESS_KEY. Read once with terraform output -raw; never commit it."
  value       = aws_iam_access_key.writer.secret
  sensitive   = true
}
