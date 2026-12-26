variable "region" {
  description = "Interim region (ADR-0010)."
  type        = string
  default     = "fra1"
}

variable "backup_region" {
  type    = string
  default = "ams3"
}

variable "bucket_prefix" {
  description = "Prefix for globally unique bucket names."
  type        = string
  default     = "uwh-prod"
}

variable "alert_emails" {
  description = "On-call email addresses for production alerts."
  type        = list(string)
}

variable "control_plane_health_url" {
  type    = string
  default = null
}

variable "cell_health_url" {
  type    = string
  default = null
}

variable "offsite_region" {
  description = "AWS region for the locked off-provider backup copy (Sprint 54C). Cape Town keeps it in South Africa."
  type        = string
  default     = "af-south-1"
}
