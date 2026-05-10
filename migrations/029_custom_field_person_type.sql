-- Add 'person' to the custom_field_type enum so fields can reference another person
ALTER TYPE custom_field_type ADD VALUE IF NOT EXISTS 'person';
