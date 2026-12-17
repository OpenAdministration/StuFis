---
paths:
  - 'legacy/lib/**'
---

# Lib

## Uploaded files live on the storage disk
Uploaded files (receipts under `auslagen/{id}/…`, project attachments) live on the Laravel storage disk and are read and written through `Storage`. `filedata`/`FileData` is legacy, kept only for `legacy:migrate-files-to-storage`; never store new files in the database.
