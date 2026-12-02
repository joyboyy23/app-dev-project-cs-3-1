import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { MaxHitWarning } from "@/components/MaxHitWarning";

describe("MaxHitWarning", () => {
  it("renders accessible maximum reached label", () => {
    render(<MaxHitWarning />);
    expect(screen.getByLabelText("Maximum reached")).toBeTruthy();
    expect(screen.getByText("Maximum reached")).toBeTruthy();
  });
});
