ALTER TABLE supplier_invoices
    ADD COLUMN supplier_total DECIMAL(20,2) DEFAULT NULL AFTER total,
    ADD CONSTRAINT chk_supplier_invoice_supplier_total CHECK (supplier_total >= 0);
