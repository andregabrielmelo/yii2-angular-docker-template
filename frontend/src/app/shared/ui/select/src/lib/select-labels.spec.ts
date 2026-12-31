import { ChangeDetectionStrategy, Component, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { HlmSelectImports } from '../index';
import { selectLabels } from './select-labels';

const CATEGORIES = [
  { id: 9, name: 'Storage' },
  { id: 10, name: 'Cables' },
];

@Component({
  imports: [HlmSelectImports],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <hlm-select [value]="value()" [itemToString]="label">
      <hlm-select-trigger buttonId="category">
        <hlm-select-value placeholder="Choose a category" />
      </hlm-select-trigger>
      <hlm-select-content *hlmSelectPortal>
        @for (category of categories; track category.id) {
          <hlm-select-item [value]="category.id">{{ category.name }}</hlm-select-item>
        }
      </hlm-select-content>
    </hlm-select>
  `,
})
class SelectHost {
  readonly value = signal<number | null>(9);
  readonly categories = CATEGORIES;
  readonly label = selectLabels(
    CATEGORIES,
    (category) => category.id,
    (category) => category.name,
  );
}

describe('selectLabels', () => {
  function render(value: number | null) {
    const fixture = TestBed.createComponent(SelectHost);
    fixture.componentInstance.value.set(value);
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;
    return element.querySelector('#category')!.textContent.trim();
  }

  it('maps each option value to its label, and an unknown one to nothing', () => {
    const label = selectLabels(
      CATEGORIES,
      (category) => category.id,
      (category) => category.name,
    );

    expect(label(10)).toBe('Cables');
    expect(label(11)).toBe('');
  });

  it("shows a preset value's label in the closed select, not the value", () => {
    expect(render(9)).toBe('Storage');
    expect(document.querySelector('[role="option"]')).toBeNull();
  });

  it('shows the placeholder without a value, and not the id of an unknown one', () => {
    expect(render(null)).toBe('Choose a category');
    expect(render(11)).toBe('');
  });
});
