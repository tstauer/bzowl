# File Storage

## Flysystem Configuration

- Bundle: `league/flysystem-bundle` 3.7+
- Config: `config/packages/flysystem.yaml`
- Storage name: `avatar.storage`
- Adapter: local filesystem
- Directory: `public/uploads/avatars/`

Flysystem provides an abstraction over the filesystem. Switching to S3 or another remote
storage later requires only a config change -- no application code needs to change.

## AvatarManager

Located at `src/Service/AvatarManager.php`.

This service handles avatar uploads for both `UserEntity` and `TeamEntity`.

### Responsibilities

- Generates unique, URL-safe filenames using `SluggerInterface` and `uniqid()`
- Deletes the previous avatar before uploading a replacement
- Logs errors via `LoggerInterface`
- Stores only the generated filename/path needed by the entity; never trust or persist
  the client-provided original filename as an application identifier

### Public Methods

| Method                                    | Description                        |
|-------------------------------------------|------------------------------------|
| `uploadAvatar(UploadedFile, entity)`      | Stores file, sets path on entity   |
| `removeAvatar(entity)`                    | Deletes file, clears path on entity|

## Upload Flow

1. A form type defines an unmapped `FileType` field with a `File` constraint
   (max size 2 MB, allowed MIME types: `image/jpeg`, `image/png`, `image/webp`)
2. The controller checks whether the form field contains data:
   ```php
   $avatarFile = $form->get('avatar')->getData();
   ```
3. If a file is present, the controller delegates to `AvatarManager`:
   ```php
   $avatarManager->uploadAvatar($avatarFile, $entity);
   ```
4. If the user checks a "remove avatar" checkbox, the controller calls:
   ```php
   $avatarManager->removeAvatar($entity);
   ```
5. The entity is flushed by Doctrine as part of the normal form-handling flow

## Extending to Other File Types

To support a new upload type (for example, map screenshots):

1. Create a new Flysystem storage in `config/packages/flysystem.yaml`
2. Create a manager service similar to `AvatarManager`
3. Add the corresponding form field and constraint
4. Wire the manager into the relevant controller

Keep each storage adapter and manager focused on a single file category.

## Upload Safety Checklist

- Validate size and MIME type at the form boundary.
- Generate server-side filenames; do not expose user-provided names as storage keys.
- Keep uploaded files outside executable code paths, or serve them only as static files.
- Log storage errors with structured context, but never log file contents.
- Add tests for replace/remove behavior when changing manager logic.

## See also

- [Docker and Environment](docker-and-environment.md) -- `APP_SHARE_DIR` and volume mounts
- [Fixtures and Factories](fixtures-and-factories.md) -- seeding avatars in development
