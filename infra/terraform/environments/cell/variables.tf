variable "cell_key" {
  description = "The cell's key from the control plane, like za-e1."
  type        = string
  validation {
    condition     = can(regex("^[a-z]{2}-(e)?[0-9]+$", var.cell_key))
    error_message = "Use the key HQ gave, like za-e1."
  }
}

variable "kind" {
  description = "enterprise (one customer) or shared."
  type        = string
  default     = "enterprise"
}

variable "size" {
  type = string
  validation {
    condition     = contains(["small", "medium", "large"], var.size)
    error_message = "Size is small, medium or large."
  }
}

variable "region" {
  description = "Interim region (ADR-0010)."
  type        = string
  default     = "fra1"
}

variable "vpc_ip_range" {
  description = "A /16 not used by another cell; the workflow derives it from the cell number."
  type        = string
}

variable "origin_url" {
  description = "Where the edge reaches the cell (https://<key>.cells.<domain>)."
  type        = string
}

variable "backup_region" {
  type    = string
  default = "ams3"
}

variable "bucket_prefix" {
  type    = string
  default = "uwh-prod"
}

variable "alert_emails" {
  type = list(string)
}
