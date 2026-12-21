variable "region" {
  type    = string
  default = "fra1"
}

variable "registry_name" {
  description = "Globally unique container registry name."
  type        = string
  default     = "unified-work-hub"
}

variable "files_bucket_name" {
  description = "Globally unique Spaces bucket name for staging files."
  type        = string
  default     = "uwh-staging-1-files"
}

variable "alert_emails" {
  description = "Who gets staging alerts."
  type        = list(string)
  default     = []
}
