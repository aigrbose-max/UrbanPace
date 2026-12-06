# UrbanPace

Интернет-магазин обуви для курсового проекта Гондалева Андрея Ивановича, группа 4ИСИП-823. В учебном каталоге 40 моделей. У всех моделей указаны существующие бренды и названия. Изображения, цены и остатки демонстрационные. Слайдер на главной переключает четыре подборки каждые 5,5 секунды..

Названия сверялись по каталогам [New Balance](https://www.newbalance.com/shoes/), [adidas](https://www.adidas.com/us/kids-casual-laces), [Nike](https://www.nike.com/w/nike-nike-easyon-7yfbza7xna) и [ASICS](https://www.asics.com/us/en-us/sportstyle/c/AA11000000/).

Названия дерби, ботинок, балеток и лоферов сверялись по карточкам производителей. [Dr. Martens](https://www.drmartens.com/us/en/1461-bex-smooth-leather-oxford-shoes-black/p/21084001), [Red Wing](https://www.redwingshoes.com/mens/heritage/classic-moc/classic-moc-08836.html), [Repetto](https://repetto.com/en/products/cendrillon-ballerinas-deep-wine-red-v1790ve-1415-en), [G.H.BASS](https://www.ghbass.com/products/women-whitney-weejuns-penny-loafer-light-brown), [Merrell](https://www.merrell.com/US/en/moab-3-mid/52467M.html).

## Запуск на Windows

Откройте [локальную витрину](http://127.0.0.1:8088/), если сервер уже запущен. Для повторного запуска откройте `start.cmd` или выполните команду из папки проекта.

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\dev.ps1
```

Нужны PHP 8.3 и MySQL 8.0. Скрипт находит проверенную сборку PHP из рабочей папки или из PATH. Для MySQL подходит установленный Open Server Panel с модулем MySQL 8.0. Пути к другим установкам передаются через `-Php` и `-MysqlHome`. Инструкция также описывает запуск на Apache 2.4, создание администратора и восстановление базы.

[Развёртывание и учебные учётные записи](docs/Развёртывание.md)

## Что можно проверить

- Покупатель выбирает цвет и размер, добавляет обувь в избранное и корзину, оформляет заказ и отслеживает его в личном кабинете. Учебный промокод `PACE10` уменьшает стоимость позиций на 10%.
- Менеджер подтверждает заказ, уточняет сведения, отмечает подготовку и получение через партнёра, рассматривает отмену или возврат.
- Контент-менеджер ведёт категории, модели, фотографии, цены и варианты, а также модерирует отзывы после покупки.
- Администратор управляет ролями, промокодами и отчётами. Операции по заказу сохраняются в истории. Письма поступают в локальный почтовый ящик `storage/mail` в формате `.eml`.

Учебная онлайн-оплата и возврат используют имитатор. Доставка и самовывоз моделируются через партнёра, а менеджер фиксирует результат в системе.

[Руководство пользователя](docs/Руководство.md) · [Реализация](docs/Реализация.md) · [Протокол проверки](docs/Проверка.md) · [Устройство базы данных](database/README.md)

## Исходники

`public` содержит входную страницу и ресурсы витрины. `app` содержит обработчики, шаблоны, права доступа и бизнес-правила. В `database` находятся логическая и физическая модели и примеры SQL-запросов, в `scripts` — развёртывание, учебные данные и резервное копирование.

Файлы повседневной работы, база, сессии, локальная конфигурация и добавленные через панель фотографии хранятся отдельно от исходников. Иллюстрации демонстрационного каталога и слайдера хранятся в `public/assets/img`.

Фотографии для блока «Обувь по типу» приведены к формату WebP. Изменения и условия использования указаны ниже.

| Файл | Автор и оригинал | Лицензия | Обработка |
|---|---|---|---|
| `category-runners.webp` | [Ray Piedra, белые кроссовки](https://www.pexels.com/photo/pair-of-white-sneakers-on-white-background-1461048/) | [Pexels](https://www.pexels.com/license/) | Кадрирование и добавлены поля |
| `category-canvas.webp` | [Converse, Classic Chuck](https://commons.wikimedia.org/wiki/File:Converse-Classic_Chuck.jpg) | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) | Кадрирование и добавлены поля |
| `category-boots.webp` | [Pannet, Dr. Martens 1460](https://commons.wikimedia.org/wiki/File:Dr._Martens_1460_01.jpg) | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) | Добавлены поля |
| `category-classics.webp` | [Wikipedia-ce, A Penny Loafer](https://commons.wikimedia.org/wiki/File:A_Penny_Loafer.jpg) | [CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/) | Кадрирование, края сведены с фоном витрины |

Фото для блока «О UrbanPace» снял [Melvin Buezo](https://www.pexels.com/photo/photo-of-a-pair-of-shoes-on-steps-in-a-park-18946587/). Снимок хранится в `about-urbanpace.webp` и используется по [лицензии Pexels](https://www.pexels.com/license/).

| Фото новой модели | Автор и оригинал | Лицензия | Обработка |
|---|---|---|---|
| `product-37.webp` | [Pannet, Dr. Martens 1460](https://commons.wikimedia.org/wiki/File:Dr._Martens_1460_03.jpg) | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) | Изменение размера и добавление полей |
| `product-38.webp` | [Архив C & J Clark, Clarks Desert Boot](https://commons.wikimedia.org/wiki/File:Clarks_Desert_Boot_in_Sand_May_14.jpg) | [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/) | Изменение размера и добавление полей |
| `product-39.webp` | [Архив C & J Clark, Clarks Wallabee](https://commons.wikimedia.org/wiki/File:Clarks_Wallabee_in_Cola_Suede.jpg) | [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/) | Изменение размера и добавление полей |
| `product-40.webp` | [Blakegripling ph, Clarks Daisy Talk](https://commons.wikimedia.org/wiki/File:Clarks_Daisy_Talk_girls_Mary_Jane_shoes.jpg) | [CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/) | Кадрирование и изменение размера |

Фотографии кроссовок `product-41.webp`–`product-44.webp` приведены к общему фону, масштабу и композиции для локальной учебной витрины. Источники изображений указаны в порядке файлов. [KICKS CREW, 740](https://www.kickscrew.com/products/new-balance-740-moonbeam-sea-salt-u7407kf), [Blue Button Shop, 9060](https://www.bluebuttonshop.com/PDETAILS/M/114883/New-Balance-U9060GRY-Rain-Cloud-Grey-U9060GRY), [New Balance, 990v4](https://www.newbalance.com/pd/made-in-usa-990v4/U990V4-53042.html?dwvar_U990V4-53042_style=U990GE4), [Solesense, 327 Lace Kids](https://www.solesense.com/en/new-balance-327-casual-silver-birch-gs327fe-030).
