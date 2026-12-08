-- «Что рядом» у ЖК (app/nearby.php): итог по OpenStreetMap — по видам (школы, сады, метро…) сколько и ближайшее; когда обновляли.
ALTER TABLE complexes ADD COLUMN nearby TEXT;
ALTER TABLE complexes ADD COLUMN nearby_at TEXT;
