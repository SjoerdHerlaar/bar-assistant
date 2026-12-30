# Barcode dataset

Bottles by barcode, with the weights needed to tell how much is left in them. Nothing in the app reads these files yet.

## Data structure

- One file per barcode in `data/`, named after the barcode: `5000329002193.json`.
- `schema.json` defines the fields. `_ingredient_id` is the `_id` of an ingredient in [bar-assistant/data](https://github.com/bar-assistant/data).
- Contents in grams = measured weight - `empty_weight_g`.
- `*_samples` is the number of bottles in the average weight.

A complete entry looks like this (made-up product):

```json
{
    "_id": "2000000000015",
    "_ingredient_id": "gin",
    "name": "Example gin",
    "brand": "Example brand",
    "bottle_size_ml": 700,
    "abv": 40,
    "full_weight_g": 1165,
    "full_weight_samples": 2,
    "empty_weight_g": 498.5,
    "empty_weight_samples": 1
}
```

## Adding a bottle

- Copy the values from the label. Don't copy data from Open Food Facts, its license (ODbL) can't be mixed into this dataset.
- Weigh bottles with their cap on.
- Only fill in `empty_weight_g` for a bottle that was really weighed empty. Leave out what you don't know.
