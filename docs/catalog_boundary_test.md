# TC-BND-01 (Boundary / invalid input)
Requirement: product page rejects invalid or unknown IDs safely.
Preconditions: schema.sql and seed.sql imported.
Steps: open product.php?id=X for each value.
Test data: 1, 20, 0, 21, -1, abc
Expected: 1 and 20 show the product; all others show "Product not found" (HTTP 404), no SQL error.
Actual: ____   Pass/Fail: ____   Evidence: ____
