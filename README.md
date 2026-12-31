# Blockberg Media

A free file manager and media library for any PHP app. Works with any editor, or none.

![The library: folders on the left, pictures in the middle, the details of the chosen one on the right](https://raw.githubusercontent.com/ShareableStudio/blockberg-media/main/docs/images/library.png)

## Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Quick start](#quick-start)
- [Blockberg Floes](#blockberg-floes)
- [Documentation](#documentation)
- [Credits](#credits)
- [Licence](#licence)

## Features

**For the people who use it**

- Folders, search, sorting and a filter by type, as a grid or a list
- Upload by dropping files anywhere on the page
- Rename, move, duplicate, delete and download, with buttons or a right click
- Alt text and caption for every picture
- A picture editor: crop, turn, mirror, make smaller, and save over the file or as a copy
- In English and Vietnamese, with the keyboard, and on a phone

**For your app**

- A picker for your forms and for TinyMCE, CKEditor and Tiptap: one script, one attribute
- No database, no framework, no Node. Packages for Laravel, Symfony and Yii3
- You decide who may do what, for each action and each folder
- [Blockberg Floes](#blockberg-floes), our plugins: add your own rules without changing the library
- Events, an HTTP API, and your own storage when files don't live on the server
- PHP 8.2 – 8.6, with GD or Imagick for thumbnails and image editing

**Safe by default**

- Everything is refused until you say who may use it
- Only known file types, and the content has to match the name
- On Apache an uploaded script never runs; nginx needs one rule, which is in the docs
- The place where a photo was taken is removed from JPEG files

[How it protects your site](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/security.md)

## Screenshots

| The picker, over your own page | The picture editor |
|---|---|
| ![The picker with a picture chosen and the button Insert](https://raw.githubusercontent.com/ShareableStudio/blockberg-media/main/docs/images/picker.png) | ![The picture editor with a crop of 16:9](https://raw.githubusercontent.com/ShareableStudio/blockberg-media/main/docs/images/editor.png) |

<img src="https://raw.githubusercontent.com/ShareableStudio/blockberg-media/main/docs/images/phone.png" width="260" alt="The library on a phone">

## Quick start

```
composer require blockberg/media
```

```php
// media.php
session_start();
require 'vendor/autoload.php';

use Blockberg\Media\{Config, MediaLibrary};

(new MediaLibrary(new Config(
    folder: __DIR__ . '/uploads',
    url: '/uploads',
    access: fn (): bool => isset($_SESSION['user_id']),
)))->run();
```

```html
<input id="cover" name="cover">
<button type="button" data-blockberg-media="#cover" data-types="image">Choose</button>
<script src="media.php?r=picker.js"></script>
```

## Blockberg Floes

A floe is a plugin of Blockberg: a piece of ice next to the big one. `SlugNames` comes with the library and turns
`Ảnh Đẹp.JPG` into `anh-dep.jpg`:

```php
use Blockberg\Media\Floe\SlugNames;

new Config(
    // ...
    floes: [new SlugNames()],
);
```

## Documentation

- [Getting started](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/getting-started.md), also on XAMPP without Composer
- [The picker](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/picker.md) and [text editors](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/editors.md)
- [Laravel, Symfony and Yii3](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/frameworks.md)
- [Configuration](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/configuration.md)
- [Blockberg Floes](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/floes.md): use one, or write your own
- [HTTP API](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/http-api.md)
- [Security, and the rule nginx needs](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/security.md)
- [Report a vulnerability](https://github.com/ShareableStudio/blockberg-media/blob/main/SECURITY.md)

## Credits

The idea started with [fileimagemanager](https://github.com/radekhulan/fileimagemanager) by Radek Hulán. The code
of Blockberg Media is written from scratch.

## Licence

MIT. See [LICENSE](LICENSE).
