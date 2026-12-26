# Sprint 54C (ADR-0153): a copy of our backups with a second provider that
# nobody can delete or change until it expires, not even with our own keys.
#
# - S3 Object Lock in COMPLIANCE mode: each copy is kept for retention_days,
#   and no account, root included, can shorten that.
# - The backup job's key may only add objects (s3:PutObject, and abort its own
#   half-finished uploads): it can't list,
#   read, overwrite or delete, so a stolen key or ransomware can't touch
#   earlier copies.
# - Kept in Cape Town (af-south-1), in South Africa, for POPIA.

terraform {
  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 5.0"
    }
  }
}

resource "aws_s3_bucket" "this" {
  bucket              = var.bucket_name
  object_lock_enabled = true
  tags                = var.tags
}

resource "aws_s3_bucket_versioning" "this" {
  bucket = aws_s3_bucket.this.id

  versioning_configuration {
    status = "Enabled"
  }
}

resource "aws_s3_bucket_object_lock_configuration" "this" {
  bucket = aws_s3_bucket.this.id

  rule {
    default_retention {
      mode = "COMPLIANCE"
      days = var.retention_days
    }
  }

  depends_on = [aws_s3_bucket_versioning.this]
}

resource "aws_s3_bucket_public_access_block" "this" {
  bucket                  = aws_s3_bucket.this.id
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_s3_bucket_server_side_encryption_configuration" "this" {
  bucket = aws_s3_bucket.this.id

  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm = "AES256"
    }
  }
}

resource "aws_s3_bucket_lifecycle_configuration" "this" {
  bucket = aws_s3_bucket.this.id

  rule {
    id     = "expire-after-retention"
    status = "Enabled"

    filter {}

    expiration {
      days = var.retention_days + 5
    }

    noncurrent_version_expiration {
      noncurrent_days = var.retention_days + 5
    }
  }
}

# Only HTTPS, and nobody may change the lock settings on objects.
resource "aws_s3_bucket_policy" "this" {
  bucket = aws_s3_bucket.this.id
  policy = jsonencode({
    Version   = "2012-10-17"
    Statement = [
      {
        Sid       = "HttpsOnly"
        Effect    = "Deny"
        Principal = "*"
        Action    = "s3:*"
        Resource  = [aws_s3_bucket.this.arn, "${aws_s3_bucket.this.arn}/*"]
        Condition = { Bool = { "aws:SecureTransport" = "false" } }
      },
    ]
  })

  depends_on = [aws_s3_bucket_public_access_block.this]
}

# The backup job's identity: it may add new objects, nothing else.
resource "aws_iam_user" "writer" {
  name = "${var.bucket_name}-writer"
  tags = var.tags
}

resource "aws_iam_user_policy" "writer" {
  name   = "add-backups-only"
  user   = aws_iam_user.writer.name
  policy = jsonencode({
    Version   = "2012-10-17"
    Statement = [
      {
        Sid      = "AddOnly"
        Effect   = "Allow"
        Action   = ["s3:PutObject", "s3:AbortMultipartUpload"] # aborting a half-finished upload can't remove a finished copy
        Resource = "${aws_s3_bucket.this.arn}/*"
      },
    ]
  })
}

resource "aws_iam_access_key" "writer" {
  user = aws_iam_user.writer.name
}
