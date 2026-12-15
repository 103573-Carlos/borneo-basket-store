# \# TC-BND-01: Product page boundary and invalid input

# 

# | Field | Detail |

# |---|---|

# | ID | TC-BND-01 |

# | Category | Boundary / invalid input |

# | Requirement | The product page shows valid products and rejects invalid or unknown IDs safely |

# | Preconditions | schema.sql and seed.sql imported (20 products, IDs 1 to 20); Apache and MySQL running |

# | Steps | Open http://localhost/borneo-basket-store/public/product.php?id=X for each value of X below |

# 

# | Test data (id) | Expected | Actual | Pass/Fail | Evidence |

# |---|---|---|---|---|

# | 1 | Product page (Bamboo Cup Set) | Bamboo Cup Set page shown (RM 28.00, 20 in stock) | Pass | evidence/TC-BND-01\_id-1.png |

# | 20 | Product page (Sago Serving Tray) | Sago Serving Tray page shown (RM 65.00, 8 in stock) | Pass | evidence/TC-BND-01\_id-20.png |

# | 0 | "Product not found" (HTTP 404), no SQL error | "Product not found" page shown, no error text | Pass | evidence/TC-BND-01\_id-0.png |

# | 21 | "Product not found" (HTTP 404), no SQL error | "Product not found" page shown, no error text | Pass | evidence/TC-BND-01\_id-21.png |

# | -1 | "Product not found" (HTTP 404), no SQL error | "Product not found" page shown, no error text | Pass | evidence/TC-BND-01\_id-minus1.png |

# | abc | "Product not found" (HTTP 404), no SQL error | "Product not found" page shown, no error text | Pass | evidence/TC-BND-01\_id-abc.png |

# 

# Overall result: Pass (6 of 6).

