variable "name" {
  description = "Cell name, e.g. \"staging-1\" or \"za-1\". Used as a prefix for every resource."
  type        = string
  validation {
    condition     = can(regex("^[a-z0-9-]{3,24}$", var.name))
    error_message = "Use 3-24 lowercase letters, digits or hyphens."
  }
}

variable "region" {
  description = "DigitalOcean region slug. No African region exists; fra1 or lon1 are closest to South Africa (see ADR-0010)."
  type        = string
  default     = "fra1"
}

variable "vpc_ip_range" {
  description = "Private network range for the cell."
  type        = string
  default     = "10.20.0.0/16"
}

variable "kubernetes_node_size" {
  description = "Droplet size for Kubernetes worker nodes."
  type        = string
  default     = "s-2vcpu-4gb"
}

variable "kubernetes_min_nodes" {
  type    = number
  default = 2
}

variable "kubernetes_max_nodes" {
  type    = number
  default = 5
}

variable "kubernetes_ha" {
  description = "Highly available control plane (recommended for production cells)."
  type        = bool
  default     = false
}

variable "postgres_size" {
  type    = string
  default = "db-s-1vcpu-2gb"
}

variable "postgres_node_count" {
  description = "1 for staging; 2+ for production (primary plus standby)."
  type        = number
  default     = 1
}

variable "valkey_size" {
  type    = string
  default = "db-s-1vcpu-1gb"
}

variable "spaces_bucket_name" {
  description = "Globally unique name for the cell's file storage bucket."
  type        = string
}

variable "tags" {
  type    = list(string)
  default = []
}

variable "brand_bucket_name" {
  description = "Globally unique name for the public brand assets bucket (logos)."
  type        = string
}

variable "backup_bucket_name" {
  description = "Globally unique name for the encrypted database backups bucket."
  type        = string
}

variable "backup_region" {
  description = "Region for backup copies; must differ from the cell's region."
  type        = string
  default     = "ams3"
}

variable "backup_retention_days" {
  description = "How long our own nightly database copies are kept."
  type        = number
  default     = 35
}

variable "alert_emails" {
  description = "Who gets alerts (node load, health checks)."
  type        = list(string)
}

variable "health_url" {
  description = "Public health endpoint, e.g. https://status-za-1.example/api/v1/health. Null skips uptime checks."
  type        = string
  default     = null
}
