variable "bucket_name" {
  description = "Globally unique name for the locked backup bucket."
  type        = string
}

variable "retention_days" {
  description = "How long each copy is locked (and kept). Matches the main backups."
  type        = number
  default     = 35
}

variable "tags" {
  type    = map(string)
  default = {}
}
